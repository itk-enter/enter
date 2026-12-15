<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Ngsi\NgsiEntity;
use App\SourceImporter\AbstractSourceImporter;

/**
 * Makes the entity of a post that is valid: a new entity in the data set of
 * the client and the model.
 *
 * The post is in the simplified form of NGSI-LD. The factory gives each
 * attribute the NGSI-LD type of the metadata: Property, GeoProperty or
 * Relationship. Then it sets the attributes of the application. The
 * contributor of the post goes into additionalInformation.contribution, with
 * the id of the post and the time, so that all the facts of the post are in
 * one place.
 *
 * For example, the client "enter-maps" posts {"type": "<the full type of
 * Bench>", "location": {…}, "seats": 3} with the version "v1". The entity is
 *
 *     {"id": "urn:ngsi-ld:Bench:contrib:enter-maps:Bench-6f1c…", "type": "Bench",
 *      "location": {"type": "GeoProperty", "value": {…}},
 *      "seats": {"type": "Property", "value": 3},
 *      "sourceId": {"type": "Property", "value": "contrib:enter-maps:Bench"},
 *      "metadataVersion": {"type": "Property", "value": "v1"},
 *      "additionalInformation": {"type": "Property", "value": {"contribution":
 *          {"post": "6f1c…", "time": "2026-12-15T10:00:00+00:00", "contributor": "3f9a…"}}}}
 */
final readonly class PostedEntityFactory
{
    /**
     * The field of the post, and the key of the contribution, that holds the
     * identifier of the person that made the post. Only the client can trace
     * it back to the person.
     */
    public const string CONTRIBUTOR = 'contributor';

    /**
     * The key of additionalInformation that holds the facts of the post: its
     * id, the time and the contributor.
     */
    public const string CONTRIBUTION_KEY = 'contribution';

    /**
     * Makes the entity of a post.
     *
     * @param array<string, mixed> $attributes  the attributes of the post, without "type", "metadataVersion" and
     *                                          "contributor"
     * @param array<string, mixed> $metadata    the metadata of the model in the version of the post
     * @param string               $version     the version of the metadata of the post, for example "v1"
     * @param string|null          $contributor the identifier of the person, or null
     * @param string               $post        the id of the post, a UUID
     */
    public function make(ContributionDataSet $dataSet, array $attributes, array $metadata, string $version, ?string $contributor, string $post, \DateTimeImmutable $time): NgsiEntity
    {
        $entity = new NgsiEntity(\sprintf('urn:ngsi-ld:%s:%s-%s', $dataSet->model, $dataSet->id, $post), $dataSet->model);

        foreach ($attributes as $name => $value) {
            match ($metadata['attributes'][$name]['x-ngsi']['type'] ?? null) {
                'GeoProperty' => $entity->setAttribute($name, ['type' => 'GeoProperty', 'value' => $value]),
                'Relationship' => $entity->setAttribute($name, ['type' => 'Relationship', 'object' => $value]),
                default => $entity->setProperty($name, $value),
            };
        }

        $entity->setProperty(AbstractSourceImporter::SOURCE_ID_ATTRIBUTE, $dataSet->id);
        $entity->setProperty(AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, $version);
        $contribution = ['post' => $post, 'time' => $time->format(\DATE_ATOM)];
        if (null !== $contributor) {
            $contribution[self::CONTRIBUTOR] = $contributor;
        }
        $entity->additionalInformation([self::CONTRIBUTION_KEY => $contribution]);

        return $entity;
    }

    /**
     * The context of the entity: the context of the model in the version of
     * the post, or the context of the data set if the metadata has none.
     *
     * @param array<string, mixed> $metadata the metadata of the model in the version of the post
     */
    public static function contextUrl(ContributionDataSet $dataSet, array $metadata): string
    {
        $context = $metadata['source']['context'] ?? null;

        return \is_string($context) ? $context : $dataSet->contextUrl;
    }
}
