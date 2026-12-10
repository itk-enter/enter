<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Source\Definition;

/**
 * The data set of the posts of one client, for one model.
 *
 * The id is the source id that the application gives each entity that the
 * client posts: "contrib-", the id of the client and the model in small
 * letters with hyphens. All the data sets of one client share the dataset
 * "contrib-" and the id of the client, as the sources of one feed share a
 * dataset.
 *
 * For example, the client "park-app" with the model "PublicToilet" has the
 * data set "contrib-park-app-public-toilet" in the dataset "contrib-park-app".
 */
final readonly class ContributionDataSet
{
    /**
     * The start of the source id and of the dataset of each client.
     */
    public const string PREFIX = 'contrib-';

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
        $this->dataset = self::PREFIX.$client;
        $this->id = $this->dataset.'-'.strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $model));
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
