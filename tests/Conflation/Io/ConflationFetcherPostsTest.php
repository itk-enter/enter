<?php

declare(strict_types=1);

namespace App\Tests\Conflation\Io;

use App\Broker\NgsiLdBroker;
use App\Conflation\Conflation;
use App\Conflation\ConflationManager;
use App\Conflation\Io\ConflationFetcher;
use App\Conflation\MergeByLocation\OneToOneClosestFirst;
use App\SourceManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests that the fetcher does not take the attributes of a post that tell
 * about the post, not about the thing.
 */
class ConflationFetcherPostsTest extends TestCase
{
    public function testItLeavesOutTheContributorAndTheContributionOfAPost(): void
    {
        $post = [
            'id' => 'urn:ngsi-ld:Bench:contrib:enter-maps:Bench-6f1c',
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [10.21, 56.15]],
            'properties' => [
                'sourceId' => 'contrib:enter-maps:Bench',
                'seats' => 3,
                'contributor' => '3f9a7c',
                'additionalInformation' => ['contribution' => ['post' => '6f1c', 'time' => '2026-12-15T10:00:00+00:00'], 'kind' => 'bench'],
            ],
        ];
        $client = new MockHttpClient(new MockResponse(json_encode(['type' => 'FeatureCollection', 'features' => [$post]], \JSON_THROW_ON_ERROR)));
        $fetcher = new ConflationFetcher(new SourceManager([]), new NgsiLdBroker($client, 'http://broker.example'), new NullLogger(), new ConflationManager([]));

        $records = $fetcher->fetch(new Conflation(
            id: 'merged-benches',
            title: 'Merged benches',
            description: 'Benches merged from several data sets.',
            resultModel: 'Bench',
            defining: ['Bench'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
        ));

        $this->assertCount(1, $records);
        $this->assertSame(['seats' => 3, 'additionalInformation.kind' => 'bench'], $records[0]->attributes);
    }
}
