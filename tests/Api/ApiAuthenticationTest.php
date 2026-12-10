<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Api\ApiProblem;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the key and the limit of failed keys of the API, with the client
 * enter-maps and the key "test-key-enter-maps" of .env.test.
 */
class ApiAuthenticationTest extends WebTestCase
{
    private const string KEY = 'test-key-enter-maps';

    /**
     * Empties the state of the limiters, so that each test starts with all the requests of each limit.
     */
    protected function setUp(): void
    {
        self::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        self::ensureKernelShutdown();
    }

    public function testARequestWithoutAKeyIsRefused(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_POST, '/api/entities');

        $this->assertResponseStatusCodeSame(401);
        $this->assertResponseHeaderSame('Content-Type', ApiProblem::CONTENT_TYPE);
        $this->assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
        $this->assertSame('The request has no API key. Give it as "Authorization: Bearer <key>".', self::problem($client)['title']);
    }

    public function testAKeyThatNoClientHasIsRefused(): void
    {
        $client = static::createClient();
        self::post($client, 'not-a-key');

        $this->assertResponseStatusCodeSame(401);
        $this->assertResponseHeaderSame('WWW-Authenticate', 'Bearer error="invalid_token"');
        $this->assertSame('The API key is not valid.', self::problem($client)['title']);
    }

    public function testTheKeyOfAClientGoesThrough(): void
    {
        $client = static::createClient();
        self::post($client, self::KEY);

        // The endpoint does not store posts yet.
        $this->assertResponseStatusCodeSame(501);
        $this->assertSame('enter-maps', self::problem($client)['client']);
    }

    public function testTooManyFailedKeysBlockTheIpAddressAlsoForAValidKey(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 10; ++$i) {
            self::post($client, 'guess-'.$i);
            $this->assertResponseStatusCodeSame(401);
        }

        self::post($client, self::KEY);

        $this->assertResponseStatusCodeSame(429);
        $this->assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
        $this->assertSame('Too many requests with a key that is not valid. Try again later.', self::problem($client)['title']);
    }

    public function testThePagesOutsideTheApiNeedNoKey(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models');

        $this->assertResponseIsSuccessful();
    }

    private static function post(KernelBrowser $client, string $key): void
    {
        $client->request(Request::METHOD_POST, '/api/entities', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$key]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function problem(KernelBrowser $client): array
    {
        /** @var array<string, mixed> $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $problem;
    }
}
