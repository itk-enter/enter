<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\ApiProblem;
use App\Api\ClientUser;
use App\Contribution\PostReceiver;
use App\Contribution\PostRefusedException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The API where the clients post entities.
 */
final class ApiController extends AbstractController
{
    #[Route('/api/entities', name: 'app_api_entities', methods: [Request::METHOD_POST])]
    public function entities(Request $request, #[CurrentUser] ClientUser $user, PostReceiver $receiver): Response
    {
        if ('json' !== $request->getContentTypeFormat()) {
            return ApiProblem::response(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'The body must be JSON, with "Content-Type: application/json".');
        }

        try {
            $id = $receiver->receive($request->getContent(), $user->client->id);
        } catch (PostRefusedException $exception) {
            return ApiProblem::response($exception->status, $exception->getMessage(), [] === $exception->errors ? [] : ['errors' => $exception->errors]);
        }

        return new JsonResponse(['id' => $id], Response::HTTP_CREATED, ['Location' => '/ngsi-ld/v1/entities/'.rawurlencode($id)]);
    }
}
