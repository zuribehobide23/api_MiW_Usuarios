<?php

namespace App\Controller;

use App\Entity\{Result, User};
use App\Utility\Utils;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

use function in_array;

/**
 * Class ApiResultsQueryController
 *
 * @package App\Controller
 */
#[Route(
    path: ApiResultsQueryInterface::RUTA_API,
    name: 'api_results_'
)]
class ApiResultsQueryController extends AbstractController implements ApiResultsQueryInterface
{
    private const string HEADER_CACHE_CONTROL = 'Cache-Control';
    private const string HEADER_ETAG = 'ETag';
    private const string HEADER_ALLOW = 'Allow';
    private const string ROLE_ADMIN = 'ROLE_ADMIN';

    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    /**
     * @see ApiResultsQueryInterface::cgetAction()
     *
     * @throws JsonException
     */
    #[Route(
        path: ".{_format}/{sort?id}",
        name: 'cget',
        requirements: [
            'sort' => "id|result|user|time",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => 'json', 'sort' => 'id' ],
        methods: [ Request::METHOD_GET, Request::METHOD_HEAD ],
    )]
    public function cgetAction(Request $request): Response
    {
        $format = Utils::getFormat($request);
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        $order = strval($request->attributes->get('sort'));
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        $criteria = $this->isGranted(self::ROLE_ADMIN)
            ? []
            : [ Result::USER_ATTR => $currentUser->getId() ];

        $results = $this->entityManager
            ->getRepository(Result::class)
            ->findBy($criteria, [ $order => 'ASC' ]);

        if (empty($results)) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format); // 404
        }

        // Caching with ETag
        $etag = md5((string) json_encode($results, JSON_THROW_ON_ERROR));
        if (($etags = $request->getETags()) && (in_array($etag, $etags, true) || in_array('*', $etags, true))) {
            return (new Response())->setNotModified(); // 304
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [ 'results' => array_map(fn (Result $r) => [ Result::RESULT_ATTR => $r ], $results) ]
                : null,
            $format,
            [
                self::HEADER_CACHE_CONTROL => 'private',
                self::HEADER_ETAG => $etag,
            ]
        );
    }

    /**
     * @see ApiResultsQueryInterface::getAction()
     *
     * @throws JsonException
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'get',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => 'json' ],
        methods: [ Request::METHOD_GET, Request::METHOD_HEAD ],
    )]
    public function getAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        /** @var Result|null $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format); // 404
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        if (!$this->isGranted(self::ROLE_ADMIN) && ($result->getUser()->getId() !== $currentUser->getId())) {
            return Utils::errorMessage( // 403
                Response::HTTP_FORBIDDEN,
                'FORBIDDEN: you don\'t have permission to access',
                $format
            );
        }

        // Caching with ETag
        $etag = md5(json_encode($result, JSON_THROW_ON_ERROR));
        if (($etags = $request->getETags()) && (in_array($etag, $etags, true) || in_array('*', $etags, true))) {
            return (new Response())->setNotModified(); // 304
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [ Result::RESULT_ATTR => $result ]
                : null,
            $format,
            [
                self::HEADER_CACHE_CONTROL => 'private',
                self::HEADER_ETAG => $etag,
            ]
        );
    }

    /**
     * @see ApiResultsQueryInterface::optionsAction()
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'options',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ 'resultId' => 0, '_format' => 'json' ],
        methods: [ Request::METHOD_OPTIONS ],
    )]
    public function optionsAction(?int $resultId): Response
    {
        $methods = $resultId !== 0
            ? [ Request::METHOD_GET, Request::METHOD_PUT, Request::METHOD_DELETE ]
            : [ Request::METHOD_GET, Request::METHOD_POST ];
        $methods[] = Request::METHOD_OPTIONS;

        return new Response(
            null,
            Response::HTTP_NO_CONTENT,
            [
                self::HEADER_ALLOW => implode(',', $methods),
                self::HEADER_CACHE_CONTROL => 'public, inmutable'
            ]
        );
    }
    /**
     * @see ApiResultsQueryInterface::statsAction()
     */
    #[Route(
        path: '/stats.{_format}',
        name: 'stats',
        requirements: ['_format' => 'json|xml'],
        defaults: ['_format' => 'json'],
        methods: [Request::METHOD_GET, Request::METHOD_HEAD],
        priority: 10,
    )]
    public function statsAction(Request $request): Response
    {
        $format = Utils::getFormat($request);
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        $repository = $this->entityManager->getRepository(Result::class);

        $results = $this->isGranted(self::ROLE_ADMIN)
            ? $repository->findAll()
            : $repository->findBy([Result::USER_ATTR => $currentUser->getId()]);

        return Utils::apiResponse(
            Response::HTTP_OK,
            $request->isMethod(Request::METHOD_GET)
                ? $this->calculateStats($results)
                : null,
            $format
        );
    }
    /**
     * @param list<Result> $results
     * @return array{count: int, sum: int, min?: int, max?: int, avg?: float}
     */
    private function calculateStats(array $results): array
    {
        if ($results === []) {
            return [
                'count' => 0,
                'sum' => 0,
            ];
        }

        $values = array_map(
            static fn (Result $result): int => $result->getResult(),
            $results
        );
        $count = count($values);
        $sum = array_sum($values);

        return [
            'count' => $count,
            'sum' => $sum,
            'min' => min($values),
            'max' => max($values),
            'avg' => round($sum / $count, 2),
        ];
    }
}
