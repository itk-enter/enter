<?php

declare(strict_types=1);

namespace App\Controller;

use App\ModelMetadata\MetadataCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the metadata of the data models as JSON.
 */
final class ModelController extends AbstractController
{
    private const string MODEL = '[A-Za-z][A-Za-z0-9]*';
    private const string VERSION = '\d+\.\d+\.\d+';

    /**
     * A recipient can keep the metadata for this time. A deploy can change the config, so the time is short.
     */
    private const int MAX_AGE = 3600;

    public function __construct(
        private readonly MetadataCatalog $catalog,
    ) {
    }

    #[Route(path: '/models.json', name: 'app_models', methods: [Request::METHOD_GET])]
    public function index(): JsonResponse
    {
        return new JsonResponse($this->catalog->index());
    }

    #[Route(path: '/models/{model}.json', name: 'app_model', requirements: ['model' => self::MODEL], methods: [Request::METHOD_GET])]
    public function current(string $model): RedirectResponse
    {
        $version = $this->catalog->current($model) ?? throw $this->createNotFoundException(\sprintf('The model "%s" has no metadata.', $model));

        return $this->redirect($this->catalog->url($model, $version));
    }

    #[Route(
        path: '/models/{model}/{version}.json',
        name: 'app_model_version',
        requirements: ['model' => self::MODEL, 'version' => self::VERSION],
        methods: [Request::METHOD_GET],
    )]
    public function version(Request $request, string $model, string $version): Response
    {
        $metadata = $this->catalog->metadata($model, $version) ?? throw $this->createNotFoundException(\sprintf('The model "%s" has no metadata for version %s.', $model, $version));

        $response = new JsonResponse($metadata);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);
        $response->isNotModified($request);

        return $response;
    }
}
