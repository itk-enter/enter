<?php

declare(strict_types=1);

namespace App\Controller;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Shows the versions of the metadata of the data models and the models in each version, and sends "latest" to the
 * newest version.
 */
final class ModelController extends AbstractController
{
    #[Route('/models', name: 'app_models', methods: [Request::METHOD_GET])]
    public function index(MetadataStore $store): Response
    {
        $versions = array_reverse($store->versions());

        return $this->render('model/index.html.twig', [
            'latest' => $store->latest(),
            'versions' => array_combine($versions, array_map(static fn (string $version): int => \count($store->models($version)), $versions)),
        ]);
    }

    #[Route('/models/latest', name: 'app_model_latest_version', methods: [Request::METHOD_GET])]
    public function latestVersion(MetadataStore $store): RedirectResponse
    {
        $version = $store->latest() ?? throw new NotFoundHttpException('The metadata has no version.');

        return $this->cached($this->redirectToRoute('app_model_version', ['version' => $version]));
    }

    #[Route('/models/{version}', name: 'app_model_version', requirements: ['version' => 'v\d+'], methods: [Request::METHOD_GET])]
    public function version(MetadataStore $store, string $version): Response
    {
        if (!\in_array($version, $store->versions(), true)) {
            throw new NotFoundHttpException(\sprintf('The metadata has no version %s.', $version));
        }

        return $this->render('model/version.html.twig', [
            'version' => $version,
            'latest' => $store->latest(),
            'index' => $store->index($version),
        ]);
    }

/**
 * Sends /models/latest/{model}.json to the file of the model in the newest version of the metadata.
 */
final class ModelController extends AbstractController
{
    #[Route('/models/latest/{model}.json', name: 'app_model_latest', requirements: ['model' => '[A-Z][A-Za-z0-9]*'], methods: [Request::METHOD_GET])]
    public function latest(string $model, MetadataStore $store): RedirectResponse
    {
        $version = $store->latest();
        if (null === $version || null === $store->metadata($model, $version)) {
            throw new NotFoundHttpException(\sprintf('The newest version of the metadata has no %s.', $model));
        }

        return $this->cached($this->redirectToRoute('app_model_file', ['version' => $version, 'model' => $model]));
    }

    /**
     * Lets a client keep a redirect to the newest version for 5 minutes, the same time as the list of the versions.
     */
    private function cached(RedirectResponse $response): RedirectResponse
    {
        $response = $this->redirectToRoute('app_model_file', ['version' => $version, 'model' => $model]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }
}
