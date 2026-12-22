<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Source\Definition;

/**
 * The data set of the posts of one client, for one model. Each entity that
 * the client posts gets the id of the data set as its sourceId.
 *
 * The id is "contrib", the id of the client and the model, with ":" between
 * them. The id of a client and the name of a model cannot have ":", so the
 * parts of the id are always clear.
 *
 * In /sources.json, the data sets of one client have the same "dataset":
 * "contrib" and the id of the client. Thus a reader finds all the posts of
 * the client, as with the sources of one feed. The "dataset" is not on the
 * entity.
 *
 * For example, the client "park-app" posts a toilet. The entity in the broker
 * is
 *
 *     {"id": "urn:ngsi-ld:PublicToilet:contrib:park-app:PublicToilet-6f1c…",
 *      "type": "PublicToilet", "sourceId": "contrib:park-app:PublicToilet", …}
 *
 * and /sources.json has the data set "contrib:park-app:PublicToilet", with
 * "dataset": {"id": "contrib:park-app", "title": "Park app"}.
 */
final readonly class ContributionDataSet
{
    /**
     * The start of the source id and of the dataset of each client.
     */
    public const string PREFIX = 'contrib';

    /**
     * The character between the parts of the id.
     */
    public const string SEPARATOR = ':';

    public string $id;

    public string $dataset;

    /**
     * @param string      $client     the id of the client
     * @param string      $title      the name of the client
     * @param string|null $contact    an e-mail address or a URL, or null
     * @param string|null $licence    the URL of the licence, or null if it is not settled
     * @param string      $contextUrl the JSON-LD context of the model, from ModelContext
     */
    public function __construct(
        public string $client,
        public string $title,
        public string $publisher,
        public ?string $contact,
        public ?string $licence,
        public string $model,
        public string $contextUrl,
    ) {
        $this->dataset = self::PREFIX.self::SEPARATOR.$client;
        $this->id = self::id($client, $model);
    }

    /**
     * The id of the data set of a client and a model.
     */
    public static function id(string $client, string $model): string
    {
        return self::PREFIX.self::SEPARATOR.$client.self::SEPARATOR.$model;
    }

    /**
     * The URL of the page that describes the model, or null if the context is
     * not in a repository of data models on GitHub.
     */
    public function modelUrl(): ?string
    {
        return Definition::modelUrlOf($this->contextUrl, $this->model);
    }

    /**
     * The data set as an item of /sources.json, with the keys of a source
     * that apply to it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'publisher' => $this->publisher,
            'contact' => $this->contact,
            'model' => $this->model,
            'context_url' => $this->contextUrl,
            'licence' => $this->licence,
            'contribution' => ['client' => $this->client],
            'dataset' => [
                'id' => $this->dataset,
                'title' => $this->title,
            ],
        ];
    }
}
