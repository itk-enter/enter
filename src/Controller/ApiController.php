<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\ApiProblem;
use App\Api\ClientUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The API where the clients post entities.
 */
final class ApiController extends AbstractController
{
    /**
     * @todo Validate the entity and upsert it into the broker.
     */
    #[Route('/api/entities', name: 'app_api_entities', methods: [Request::METHOD_POST])]
    public function entities(#[CurrentUser] ClientUser $user): Response
    {
        return ApiProblem::response(Response::HTTP_NOT_IMPLEMENTED, 'The application cannot store posts yet.', ['client' => $user->client->id]);
    }
}
