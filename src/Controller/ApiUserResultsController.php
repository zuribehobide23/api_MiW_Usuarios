<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Result;
use App\Entity\User;
use App\Utility\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: ApiUserResultsInterface::RUTA_API, name: 'api_users_results_')]
class ApiUserResultsController extends AbstractController implements ApiUserResultsInterface
{
    private const string ROLE_ADMIN = 'ROLE_ADMIN';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(
        path: '/{userId}/results.{_format}',
        name: 'cget',
        requirements: [
            'userId' => '\d+',
            '_format' => 'json|xml',
        ],
        defaults: ['_format' => 'json'],
        methods: [Request::METHOD_GET, Request::METHOD_HEAD],
    )]
    public function getResultsByUserAction(Request $request, int $userId): Response
    {
        $format = Utils::getFormat($request);
        $targetUser = $this->findAuthorizedUser($userId, $format);
        if ($targetUser instanceof Response) {
            return $targetUser;
        }

        $results = $this->entityManager
            ->getRepository(Result::class)
            ->findBy([Result::USER_ATTR => $targetUser]);

        return Utils::apiResponse(
            Response::HTTP_OK,
            $request->isMethod(Request::METHOD_GET)
                ? ['results' => $results]
                : null,
            $format
        );
    }

    #[Route(
        path: '/{userId}/results.{_format}',
        name: 'delete',
        requirements: [
            'userId' => '\d+',
            '_format' => 'json|xml',
        ],
        defaults: ['_format' => 'json'],
        methods: [Request::METHOD_DELETE],
    )]
    public function deleteResultsByUserAction(Request $request, int $userId): Response
    {
        $format = Utils::getFormat($request);
        $targetUser = $this->findAuthorizedUser($userId, $format);
        if ($targetUser instanceof Response) {
            return $targetUser;
        }

        $results = $this->entityManager
            ->getRepository(Result::class)
            ->findBy([Result::USER_ATTR => $targetUser]);

        foreach ($results as $result) {
            $this->entityManager->remove($result);
        }
        $this->entityManager->flush();

        return Utils::apiResponse(Response::HTTP_NO_CONTENT, null, $format);
    }

    private function findAuthorizedUser(int $userId, string $format): User|Response
    {
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage(
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        $targetUser = $this->entityManager->getRepository(User::class)->find($userId);
        if (!$targetUser instanceof User) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        if (!$this->isGranted(self::ROLE_ADMIN) && $currentUser->getId() !== $targetUser->getId()) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        return $targetUser;
    }
}
