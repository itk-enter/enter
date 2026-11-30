<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the versions and the descriptions of a data model from its
 * repository on GitHub.
 *
 * The versions are the tags of the model, for example "PublicToilet/v0.0.2".
 * The description of a version is the file model.yaml at its tag. The
 * repository generates model.yaml from schema.json, and it has the
 * attributes of the common schemas in it already.
 */
final readonly class ModelRepository
{
    private const int TAGS_PER_PAGE = 100;

    public function __construct(
        #[Autowire(service: 'model_repository.client')]
        private HttpClientInterface $client,
    ) {
    }

    /**
     * Gets the versions of the model that the repository has a tag for.
     *
     * @return list<string> the versions, the newest first, for example ["0.0.2", "0.0.1"]
     */
    public function versions(ModelVersion $model): array
    {
        $prefix = $model->model.'/v';
        $versions = [];

        for ($page = 1;; ++$page) {
            /** @var list<array{name: string}> $tags */
            $tags = $this->client->request('GET', \sprintf('https://api.github.com/repos/%s/tags', $model->repository), [
                'query' => ['per_page' => self::TAGS_PER_PAGE, 'page' => $page],
                'headers' => ['Accept' => 'application/vnd.github+json'],
            ])->toArray();

            foreach ($tags as $tag) {
                if (str_starts_with($tag['name'], $prefix) && 1 === preg_match('/^\d+\.\d+\.\d+$/', $version = substr($tag['name'], \strlen($prefix)))) {
                    $versions[] = $version;
                }
            }

            if (\count($tags) < self::TAGS_PER_PAGE) {
                break;
            }
        }

        usort($versions, static fn (string $a, string $b): int => version_compare($b, $a));

        return $versions;
    }

    /**
     * Gets the description of one version of the model.
     *
     * @return array<string, mixed> the description of the model in model.yaml, without the name of the model around it
     *
     * @throws \UnexpectedValueException if model.yaml does not describe the model
     */
    public function modelYaml(ModelVersion $model): array
    {
        $yaml = Yaml::parse($this->client->request('GET', $model->modelYamlUrl())->getContent());
        $description = \is_array($yaml) ? ($yaml[$model->model] ?? null) : null;

        if (!\is_array($description) || !\is_array($description['properties'] ?? null)) {
            throw new \UnexpectedValueException(\sprintf('%s does not describe the properties of %s.', $model->modelYamlUrl(), $model->model));
        }

        /* @var array<string, mixed> $description */
        return $description;
    }
}
