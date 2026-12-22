<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Api\ApiProblem;
use App\Broker\NgsiLdBroker;
use App\Contribution\EntityReceiver;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests POST /api/entities with the client enter-maps of .env.test, the
 * metadata in models/ and a broker that the test replaces.
 */
class PostEntityTest extends WebTestCase
{
    private const string KEY = 'test-key-enter-maps';

    private const string BENCH = 'https://itk-enter.github.io/data-models/dataModel.PointOfInterest/Bench';

    /**
     * The entities that the broker got in the upserts.
     *
     * @var list<array<string, mixed>>
     */
    private array $upserted = [];

    protected function setUp(): void
    {
        self::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        self::ensureKernelShutdown();
    }

    public function testAValidPostIsANewEntityInTheDataSetOfTheClient(): void
    {
        $client = $this->client();
        self::post($client, self::bench(['contributor' => '3f9a7c', 'name' => 'Bænk ved søen', 'seats' => 3, 'backrest' => true, 'material' => 'wood']));

        $this->assertResponseStatusCodeSame(201);
        $id = self::json($client)['id'];
        $this->assertIsString($id);
        $this->assertMatchesRegularExpression('/^urn:ngsi-ld:Bench:contrib:enter-maps:Bench-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
        $this->assertResponseHeaderSame('Location', 'http://localhost/ngsi-ld/v1/entities/'.$id);

        $this->assertCount(1, $this->upserted);
        $entity = $this->upserted[0];
        $this->assertSame($id, $entity['id']);
        $this->assertSame('Bench', $entity['type']);
        $this->assertSame(['type' => 'GeoProperty', 'value' => ['type' => 'Point', 'coordinates' => [10.2039, 56.1629]]], $entity['location']);
        $this->assertSame(['type' => 'Property', 'value' => 3], $entity['seats']);
        $this->assertSame(['type' => 'Property', 'value' => 'wood'], $entity['material']);
        $this->assertSame(['type' => 'Property', 'value' => 'contrib:enter-maps:Bench'], $entity['sourceId']);
        $this->assertSame(['type' => 'Property', 'value' => 'v1'], $entity['metadataVersion']);
        $this->assertArrayNotHasKey('contributor', $entity);

        $contribution = $entity['additionalInformation']['value']['contribution'];
        $this->assertSame('3f9a7c', $contribution['contributor']);
        $this->assertSame(substr($id, -36), $contribution['post']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $contribution['time']));

        // The context of the model in the version of the post comes first.
        $this->assertSame('https://raw.githubusercontent.com/itk-enter/data-models/Bench/v0.0.1/dataModel.PointOfInterest/context.jsonld', $entity['@context'][0]);
    }

    public function testAPostWithoutAContributorHasNoContributor(): void
    {
        $client = $this->client();
        self::post($client, self::bench());

        $this->assertResponseStatusCodeSame(201);
        $this->assertArrayNotHasKey('contributor', $this->upserted[0]['additionalInformation']['value']['contribution']);
    }

    public function testTheBodyMustBeJson(): void
    {
        $client = $this->client();
        $client->request(Request::METHOD_POST, '/api/entities', server: ['HTTP_AUTHORIZATION' => 'Bearer '.self::KEY, 'CONTENT_TYPE' => 'text/plain'], content: '{}');

        $this->assertResponseStatusCodeSame(415);
        $this->assertResponseHeaderSame('Content-Type', ApiProblem::CONTENT_TYPE);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'not JSON' => ['{"type": ', 400, 'The post is not valid JSON: Syntax error.'];
        yield 'a list' => ['[{"type": "Bench"}]', 400, 'The post must be a JSON object: one entity.'];
        yield 'too large' => ['{"name": "'.str_repeat('a', EntityReceiver::MAX_BYTES).'"}', 413, 'The post is larger than 1000000 bytes.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unreadable')]
    public function testABodyThatIsNotOneEntityIsRefused(string $body, int $status, string $title): void
    {
        $client = $this->client();
        self::send($client, $body);

        $this->assertResponseStatusCodeSame($status);
        $this->assertSame($title, self::json($client)['title']);
        $this->assertSame([], $this->upserted);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<array{path: string, message: string}>}>
     */
    public static function notValid(): iterable
    {
        yield 'an id' => [
            self::bench(['id' => 'urn:ngsi-ld:Bench:osm-bench-1']),
            [['path' => '/id', 'message' => 'The post cannot have "id". The application makes the id of the new entity.']],
        ];
        yield 'no metadataVersion' => [
            array_diff_key(self::bench(), ['metadataVersion' => true]),
            [['path' => '/metadataVersion', 'message' => 'The post has no metadataVersion. The latest version is v1.']],
        ];
        yield 'a contributor that is not a text' => [
            self::bench(['contributor' => 42]),
            [['path' => '/contributor', 'message' => 'The contributor must be a text of 1 to 255 characters.']],
        ];
        yield 'a contributor that is too long' => [
            self::bench(['contributor' => str_repeat('a', 256)]),
            [['path' => '/contributor', 'message' => 'The contributor must be a text of 1 to 255 characters.']],
        ];
        yield 'a short name as type' => [
            self::bench(['type' => 'Bench']),
            [['path' => '/type', 'message' => 'Version v1 of the metadata has no type "Bench". Use a type from /models/v1/index.json.']],
        ];
        yield 'an attribute that the application sets' => [
            self::bench(['sourceId' => 'osm-bench']),
            [['path' => '/', 'message' => 'Additional object properties are not allowed: sourceId']],
        ];
        yield 'a value that does not fit' => [
            self::bench(['seats' => 'three']),
            [['path' => '/seats', 'message' => 'The data (string) must match the type: integer']],
        ];
    }

    /**
     * @param array<string, mixed>                       $post
     * @param list<array{path: string, message: string}> $errors
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('notValid')]
    public function testAPostThatIsNotValidIsRefusedWithTheErrors(array $post, array $errors): void
    {
        $client = $this->client();
        self::post($client, $post);

        $this->assertResponseStatusCodeSame(422);
        $problem = self::json($client);
        $this->assertSame('The post is not valid.', $problem['title']);
        $this->assertSame($errors, $problem['errors']);
        $this->assertSame([], $this->upserted);
    }

    public function testABrokerThatIsNotAvailableGives503(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 500]));
        self::post($client, self::bench());

        $this->assertResponseStatusCodeSame(503);
        $this->assertSame('The broker is not available. Try again later.', self::json($client)['title']);
        $this->assertArrayNotHasKey('errors', self::json($client));
    }

    public function testAnEntityThatTheBrokerRejectsGives502(): void
    {
        $client = $this->client(static function (string $method, string $url, array $options): MockResponse {
            /** @var list<array{id: string}> $entities */
            $entities = json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR);

            return new MockResponse(json_encode(['success' => [], 'errors' => [['entityId' => $entities[0]['id'], 'error' => ['title' => 'Bad request data']]]], \JSON_THROW_ON_ERROR), ['http_code' => 207]);
        });
        self::post($client, self::bench());

        $this->assertResponseStatusCodeSame(502);
        $this->assertSame('The broker rejected the entity: Bad request data', self::json($client)['title']);
    }

    /**
     * A browser with a broker that answers each upsert with $response, or with
     * 201 and keeps the entities.
     */
    private function client(MockResponse|\Closure|null $response = null): KernelBrowser
    {
        $client = static::createClient();
        $broker = new MockHttpClient($response ?? function (string $method, string $url, array $options): MockResponse {
            /** @var list<array<string, mixed>> $entities */
            $entities = json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR);
            array_push($this->upserted, ...$entities);

            return new MockResponse('', ['http_code' => 201]);
        });
        static::getContainer()->set(NgsiLdBroker::class, new NgsiLdBroker($broker, 'http://broker.example'));

        return $client;
    }

    /**
     * A bench with the required fields, and the given fields.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function bench(array $fields = []): array
    {
        return ['type' => self::BENCH, 'metadataVersion' => 'v1', 'location' => ['type' => 'Point', 'coordinates' => [10.2039, 56.1629]], ...$fields];
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function post(KernelBrowser $client, array $post): void
    {
        self::send($client, json_encode($post, \JSON_THROW_ON_ERROR));
    }

    private static function send(KernelBrowser $client, string $body): void
    {
        $client->request(Request::METHOD_POST, '/api/entities', server: ['HTTP_AUTHORIZATION' => 'Bearer '.self::KEY, 'CONTENT_TYPE' => 'application/json'], content: $body);
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(KernelBrowser $client): array
    {
        /** @var array<string, mixed> $json */
        $json = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $json;
    }
}
