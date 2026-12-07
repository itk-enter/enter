<?php

declare(strict_types=1);

namespace App\Controller;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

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

        $response = $this->redirectToRoute('app_model_file', ['version' => $version, 'model' => $model]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }
}
