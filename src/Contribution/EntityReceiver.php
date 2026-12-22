<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Broker\NgsiLdBroker;
use App\ModelMetadata\EntityValidator;
use App\ModelMetadata\MetadataStore;
use App\Ngsi\ReservedNameException;
use App\SourceImporter\AbstractSourceImporter;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives the post of a client: checks it, makes a new entity in the data set
 * of the client and the model, and upserts the entity into the broker.
 *
 * The post is one entity in the simplified form of NGSI-LD, as JSON. It must
 * have "type", "metadataVersion" and "location", and it can have
 * "contributor" and each attribute of the model. It cannot have "id": the
 * application makes the id, so a post cannot change an entity that exists.
 *
 * The receiver checks "metadataVersion" and "contributor" itself, and takes
 * them out of the entity. EntityValidator checks the rest against the metadata
 * of the model in that version.
 */
final readonly class EntityReceiver
{
    /**
     * The most bytes of the JSON of one post.
     */
    public const int MAX_BYTES = 1_000_000;

    /**
     * The most characters of "contributor".
     */
    public const int MAX_CONTRIBUTOR_LENGTH = 255;

    /**
     * @param list<string> $contextUrls the contexts that the application attaches to each entity, after the context
     *                                  of the model
     */
    public function __construct(
        private EntityValidator $validator,
        private MetadataStore $store,
        private ContributionDataSets $dataSets,
        private EntityFactory $factory,
        private NgsiLdBroker $broker,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(env: 'json:APP_NGSI_CONTEXT_URLS')]
        private array $contextUrls = [],
    ) {
    }

    /**
     * Stores a post of a client as a new entity.
     *
     * @param string $json   the body of the request
     * @param string $client the id of the client
     *
     * @return string the id of the new entity
     *
     * @throws EntityNotReceivedException if the post is not valid, or if the broker did not store the entity
     */
    public function receive(string $json, string $client): string
    {
        $post = self::decode($json);

        if (\array_key_exists('id', $post)) {
            throw EntityNotReceivedException::error('/id', 'The post cannot have "id". The application makes the id of the new entity.');
        }

        $version = $post[AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE] ?? null;
        if (!\is_string($version) || '' === $version) {
            throw EntityNotReceivedException::error('/metadataVersion', \sprintf('The post has no metadataVersion. The latest version is %s.', $this->store->latest() ?? 'none'));
        }

        $contributor = $post[EntityFactory::CONTRIBUTOR] ?? null;
        if (null !== $contributor && (!\is_string($contributor) || '' === $contributor || mb_strlen($contributor) > self::MAX_CONTRIBUTOR_LENGTH)) {
            throw EntityNotReceivedException::error('/contributor', \sprintf('The contributor must be a text of 1 to %d characters.', self::MAX_CONTRIBUTOR_LENGTH));
        }

        $entity = array_diff_key($post, array_flip([AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, EntityFactory::CONTRIBUTOR]));
        $errors = $this->validator->validate($entity, $version);
        if ([] !== $errors) {
            throw EntityNotReceivedException::notValid($errors);
        }

        // The validator found the type in the index, so the index has the model and the metadata.
        $model = (string) $this->store->index($version)['models'][$entity['type']]['model'];
        $metadata = (array) $this->store->metadata($model, $version);
        $dataSet = $this->dataSets->find(ContributionDataSet::id($client, $model));
        if (null === $dataSet) {
            throw EntityNotReceivedException::error('/type', \sprintf('The application does not take posts of the model %s.', $model));
        }

        $postId = self::uuid();
        try {
            $ngsiEntity = $this->factory->make($dataSet, array_diff_key($entity, ['type' => true]), $metadata, $version, $contributor, $postId, $this->clock->now());
        } catch (ReservedNameException $exception) {
            throw EntityNotReceivedException::error('/', $exception->getMessage());
        }

        $payload = $ngsiEntity->toPayload([EntityFactory::contextUrl($dataSet, $metadata), ...$this->contextUrls]);
        try {
            $result = $this->broker->upsert([$payload]);
        } catch (\Throwable $exception) {
            $this->logger->error('The broker did not store the post {post} of {client}: {error}', ['post' => $postId, 'client' => $client, 'error' => $exception->getMessage()]);

            throw new EntityNotReceivedException(Response::HTTP_SERVICE_UNAVAILABLE, 'The broker is not available. Try again later.', previous: $exception);
        }

        $rejection = $result->rejected[$ngsiEntity->id()] ?? null;
        if (null !== $rejection) {
            $this->logger->error('The broker rejected the post {post} of {client}: {reason}', ['post' => $postId, 'client' => $client, 'reason' => $rejection->reason]);

            throw new EntityNotReceivedException(Response::HTTP_BAD_GATEWAY, \sprintf('The broker rejected the entity: %s', $rejection->reason));
        }

        $this->logger->info('Stored the post {post} of {client} as {entity}.', ['post' => $postId, 'client' => $client, 'entity' => $ngsiEntity->id()]);

        return $ngsiEntity->id();
    }

    /**
     * Reads the JSON of a post. It must be a JSON object.
     *
     * @return array<string, mixed>
     *
     * @throws EntityNotReceivedException if the JSON is too large, not valid or not an object
     */
    private static function decode(string $json): array
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw new EntityNotReceivedException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, \sprintf('The post is larger than %d bytes.', self::MAX_BYTES));
        }

        try {
            $object = json_decode($json, false, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new EntityNotReceivedException(Response::HTTP_BAD_REQUEST, \sprintf('The post is not valid JSON: %s.', $exception->getMessage()), previous: $exception);
        }
        if (!$object instanceof \stdClass) {
            throw new EntityNotReceivedException(Response::HTTP_BAD_REQUEST, 'The post must be a JSON object: one entity.');
        }

        /** @var array<string, mixed> $post */
        $post = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $post;
    }

    /**
     * A random UUID, version 4.
     */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
