<?php

namespace App\Controller;

use App\Entity\{Result, User};
use App\Utility\Utils;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use JsonException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Class ApiResultsCommandController
 *
 * @package App\Controller
 */
#[Route(
    path: ApiResultsQueryInterface::RUTA_API,
    name: 'api_results_'
)]
class ApiResultsCommandController extends AbstractController implements ApiResultsCommandInterface
{
    private const string ROLE_ADMIN = 'ROLE_ADMIN';

    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    /**
     * @see ApiResultsCommandInterface::deleteAction()
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'delete',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => null ],
        methods: [ Request::METHOD_DELETE ],
    )]
    public function deleteAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        /** @var Result|null $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) { // 404 - Not Found
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        if ($response = $this->checkOwnerOrAdmin($result, $format)) {
            return $response;
        }

        $this->entityManager->remove($result);
        $this->entityManager->flush();

        return Utils::apiResponse(Response::HTTP_NO_CONTENT, null, $format);
    }

    /**
     * @see ApiResultsCommandInterface::postAction()
     */
    #[Route(
        path: ".{_format}",
        name: 'post',
        requirements: [
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => null ],
        methods: [ Request::METHOD_POST ],
    )]
    public function postAction(Request $request): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        $postData = $request->getPayload();
        if (
            !$postData->has(Result::RESULT_ATTR)
            || filter_var($postData->get(Result::RESULT_ATTR), FILTER_VALIDATE_INT) === false
        ) {
            // 422 - Unprocessable Entity -> Faltan datos o formato inválido
            return Utils::errorMessage(Response::HTTP_UNPROCESSABLE_ENTITY, null, $format);
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        $targetUserId = $currentUser->getId();

        if ($postData->has(Result::USER_ATTR)) {
            if (filter_var($postData->get(Result::USER_ATTR), FILTER_VALIDATE_INT) === false) {
                return Utils::errorMessage(Response::HTTP_BAD_REQUEST, null, $format);
            }
            $requestedUserId = (int) $postData->get(Result::USER_ATTR);
            if (!$this->isGranted(self::ROLE_ADMIN) && ($requestedUserId !== $currentUser->getId())) {
                return Utils::errorMessage( // 403
                    Response::HTTP_FORBIDDEN,
                    'FORBIDDEN: you don\'t have permission to access',
                    $format
                );
            }
            $targetUserId = $requestedUserId;
        }

        /** @var User|null $owner */
        $owner = $this->entityManager
            ->getRepository(User::class)
            ->find($targetUserId);

        if (!$owner instanceof User) { // 400 - Bad Request (usuario no existe)
            return Utils::errorMessage(Response::HTTP_BAD_REQUEST, null, $format);
        }

        $time = new DateTime('now');
        if ($postData->has(Result::TIME_ATTR) && !empty($postData->get(Result::TIME_ATTR))) {
            try {
                $time = new DateTime(strval($postData->get(Result::TIME_ATTR)));
            } catch (Exception) {
                return Utils::errorMessage(Response::HTTP_UNPROCESSABLE_ENTITY, null, $format);
            }
        }

        // 201 - Created
        $result = new Result(
            (int) $postData->get(Result::RESULT_ATTR),
            $owner,
            $time
        );

        $this->entityManager->persist($result);
        $this->entityManager->flush();

        return Utils::apiResponse(
            Response::HTTP_CREATED,
            [ Result::RESULT_ATTR => $result ],
            $format,
            [
                'Location' => $request->getScheme() . '://' . $request->getHttpHost() .
                    ApiResultsQueryInterface::RUTA_API . '/' . $result->getId(),
            ]
        );
    }

    /**
     * @see ApiResultsCommandInterface::putAction()
     *
     * @throws JsonException
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'put',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => null ],
        methods: [ Request::METHOD_PUT ],
    )]
    public function putAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        /** @var Result|null $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) { // 404 - Not Found
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        if ($response = $this->checkOwnerOrAdmin($result, $format)) {
            return $response;
        }

        // Optimistic Locking
        $etag = md5(json_encode($result, JSON_THROW_ON_ERROR));
        if (!$request->headers->has('If-Match') || $etag !== $request->headers->get('If-Match')) {
            return Utils::errorMessage(
                Response::HTTP_PRECONDITION_FAILED,
                'PRECONDITION FAILED: one or more conditions given evaluated to false',
                $format
            ); // 412
        }

        $postData = $request->getPayload();

        // result
        if ($postData->has(Result::RESULT_ATTR)) {
            if (filter_var($postData->get(Result::RESULT_ATTR), FILTER_VALIDATE_INT) === false) {
                return Utils::errorMessage(Response::HTTP_UNPROCESSABLE_ENTITY, null, $format);
            }
            $result->setResult((int) $postData->get(Result::RESULT_ATTR));
        }

        // user
        if ($postData->has(Result::USER_ATTR)) {
            if (filter_var($postData->get(Result::USER_ATTR), FILTER_VALIDATE_INT) === false) {
                return Utils::errorMessage(Response::HTTP_BAD_REQUEST, null, $format);
            }
            $requestedUserId = (int) $postData->get(Result::USER_ATTR);
            /** @var User $currentUser */
            $currentUser = $this->getUser();
            if (!$this->isGranted(self::ROLE_ADMIN) && ($requestedUserId !== $currentUser->getId())) {
                return Utils::errorMessage( // 403
                    Response::HTTP_FORBIDDEN,
                    'FORBIDDEN: you don\'t have permission to access',
                    $format
                );
            }

            /** @var User|null $targetUser */
            $targetUser = $this->entityManager
                ->getRepository(User::class)
                ->find($requestedUserId);

            if (!$targetUser instanceof User) { // 400 - Bad Request
                return Utils::errorMessage(Response::HTTP_BAD_REQUEST, null, $format);
            }
            $result->setUser($targetUser);
        }

        // time
        if ($postData->has(Result::TIME_ATTR) && !empty($postData->get(Result::TIME_ATTR))) {
            try {
                $result->setTime(new DateTime(strval($postData->get(Result::TIME_ATTR))));
            } catch (Exception) {
                return Utils::errorMessage(Response::HTTP_UNPROCESSABLE_ENTITY, null, $format);
            }
        }

        $this->entityManager->flush();

        return Utils::apiResponse(
            209, // 209 - Content Returned
            [ Result::RESULT_ATTR => $result ],
            $format
        );
    }

    private function checkAuthUser(string $format): ?Response
    {
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        return null;
    }

    private function checkOwnerOrAdmin(Result $result, string $format): ?Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();
        if (!$this->isGranted(self::ROLE_ADMIN) && ($result->getUser()->getId() !== $currentUser->getId())) {
            return Utils::errorMessage( // 403
                Response::HTTP_FORBIDDEN,
                'FORBIDDEN: you don\'t have permission to access',
                $format
            );
        }

        return null;
    }
}
