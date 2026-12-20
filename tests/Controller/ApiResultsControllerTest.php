<?php

namespace App\Tests\Controller;

use App\Controller\{
    ApiResultsCommandController,
    ApiResultsQueryController,
    ApiResultsQueryInterface,
    ApiUserResultsController,
};
use App\Entity\{Result, User};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Generator;
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Depends, Group};
use Symfony\Component\HttpFoundation\{Request, Response};

#[Group('controllers')]
#[CoversClass(ApiResultsQueryController::class)]
#[CoversClass(ApiResultsCommandController::class)]
#[CoversClass(ApiUserResultsController::class)]
class ApiResultsControllerTest extends BaseTestCase
{
    private const string RUTA_API = ApiResultsQueryInterface::RUTA_API;

    /** @var array<string,mixed> $adminHeaders */
    private static array $adminHeaders = [];

    /** @var array<string,mixed> $userHeaders */
    private static array $userHeaders = [];

    /**
     * Obtiene y cachea las cabeceras de ROLE_ADMIN con Content-Type JSON.
     *
     * @return array<string,mixed>
     */
    private function getAdminHeaders(): array
    {
        if (empty(self::$adminHeaders)) {
            self::$adminHeaders = array_merge(
                $this->getTokenHeaders(
                    self::$role_admin[User::EMAIL_ATTR],
                    self::$role_admin[User::PASSWD_ATTR]
                ),
                ['CONTENT_TYPE' => 'application/json']
            );
        }

        return self::$adminHeaders;
    }

    /**
     * Obtiene y cachea las cabeceras de ROLE_USER con Content-Type JSON.
     *
     * @return array<string,mixed>
     */
    private function getUserHeaders(): array
    {
        if (empty(self::$userHeaders)) {
            self::$userHeaders = array_merge(
                $this->getTokenHeaders(
                    self::$role_user[User::EMAIL_ATTR],
                    self::$role_user[User::PASSWD_ATTR]
                ),
                ['CONTENT_TYPE' => 'application/json']
            );
        }

        return self::$userHeaders;
    }

    /**
     * Obtiene el ETag actual de un Result mediante HEAD.
     *
     * @param int $resultId
     * @param array<string,mixed> $headers
     * @return string
     */
    private function fetchItemEtag(int $resultId, array $headers): string
    {
        self::$client->request(
            Request::METHOD_HEAD,
            self::RUTA_API . '/' . $resultId,
            [],
            [],
            $headers
        );
        $response = self::$client->getResponse();
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return (string) $response->getEtag();
    }

    /**
     * Test OPTIONS /results[/resultId] 204 No Content
     *
     * @return void
     */
    public function testOptionsResultAction204NoContent(): void
    {
        // OPTIONS /api/v1/results
        self::$client->request(Request::METHOD_OPTIONS, self::RUTA_API);
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertNotEmpty($response->headers->get('Allow'));

        // OPTIONS /api/v1/results/{id}
        self::$client->request(
            Request::METHOD_OPTIONS,
            self::RUTA_API . '/' . self::$faker->numberBetween(1, 100)
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertNotEmpty($response->headers->get('Allow'));
    }

    /**
     * Test GET/POST/PUT/DELETE /results[/{resultId}] 401 UNAUTHORIZED
     *
     * @param string $method
     * @param string $uri
     * @return void
     */
    #[DataProvider('providerRoutes401')]
    public function testResultStatus401Unauthorized(string $method, string $uri): void
    {
        self::$client->request(
            $method,
            $uri,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNAUTHORIZED
        );
    }

    /**
     * Test GET /results 404 Not Found (tabla vacía)
     *
     * @return void
     */
    public function testCGetResultAction404Empty(): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_NOT_FOUND
        );
    }

    /**
     * Test POST /results 201 Created (ROLE_ADMIN, propietario por defecto)
     *
     * @return array<string,mixed>
     */
    #[Depends('testCGetResultAction404Empty')]
    public function testPostResultAction201Created(): array
    {
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
            Result::TIME_ATTR => '2026-12-17 18:00:00',
        ];

        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders(),
            strval(json_encode($pData))
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertTrue($response->isSuccessful());
        self::assertNotNull($response->headers->get('Location'));
        self::assertJson(strval($response->getContent()));

        $result = json_decode(strval($response->getContent()), true)[Result::RESULT_ATTR];
        self::assertNotEmpty($result['id']);
        self::assertSame($pData[Result::RESULT_ATTR], $result[Result::RESULT_ATTR]);
        self::assertSame($pData[Result::TIME_ATTR], $result[Result::TIME_ATTR]);
        self::assertSame(self::$role_admin[User::EMAIL_ATTR], $result[Result::USER_ATTR][User::EMAIL_ATTR]);
        self::assertStringEndsWith(
            self::RUTA_API . '/' . $result['id'],
            (string) $response->headers->get('Location')
        );

        return $result;
    }

    /**
     * Test GET /results 404 Not Found (ROLE_USER sin resultados propios aunque exista el de admin)
     *
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    public function testCGetResultActionAsUserEmpty404(): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API,
            [],
            [],
            $this->getUserHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_NOT_FOUND
        );
    }

    /**
     * Test POST /results 201 Created (ROLE_USER sin indicar user ni time)
     *
     * @param array<string,mixed> $adminResult
     * @return array<string,mixed>
     */
    #[Depends('testPostResultAction201Created')]
    #[Depends('testCGetResultActionAsUserEmpty404')]
    public function testPostResultActionAsUser201Created(array $adminResult): array
    {
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
        ];

        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getUserHeaders(),
            strval(json_encode($pData))
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertNotNull($response->headers->get('Location'));
        $result = json_decode(strval($response->getContent()), true)[Result::RESULT_ATTR];
        self::assertNotEmpty($result['id']);
        self::assertSame($pData[Result::RESULT_ATTR], $result[Result::RESULT_ATTR]);
        self::assertSame(self::$role_user[User::EMAIL_ATTR], $result[Result::USER_ATTR][User::EMAIL_ATTR]);
        self::assertNotSame($adminResult[Result::USER_ATTR]['id'], $result[Result::USER_ATTR]['id']);
        self::assertNotEmpty($result[Result::TIME_ATTR]);

        return $result;
    }

    /**
     * Test POST /results 201 Created (ROLE_ADMIN creando un resultado para otro usuario) y limpieza
     *
     * @param array<string,mixed> $userResult
     * @return void
     */
    #[Depends('testPostResultActionAsUser201Created')]
    public function testPostResultActionAsAdminForUser201Created(array $userResult): void
    {
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
            Result::USER_ATTR => $userResult[Result::USER_ATTR]['id'],
        ];

        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders(),
            strval(json_encode($pData))
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $created = json_decode(strval($response->getContent()), true)[Result::RESULT_ATTR];
        self::assertSame($userResult[Result::USER_ATTR]['id'], $created[Result::USER_ATTR]['id']);

        // Limpia el registro temporal para mantener predecible el resto de pruebas
        self::$client->request(
            Request::METHOD_DELETE,
            self::RUTA_API . '/' . $created['id'],
            [],
            [],
            $this->getAdminHeaders()
        );
        self::assertSame(Response::HTTP_NO_CONTENT, self::$client->getResponse()->getStatusCode());
    }

    /**
     * Test GET /results 200 Ok (ROLE_ADMIN ve todos los resultados)
     *
     * @param array<string,mixed> $adminResult
     * @param array<string,mixed> $userResult
     * @return string ETag header
     */
    #[Depends('testPostResultAction201Created')]
    #[Depends('testPostResultActionAsUser201Created')]
    public function testCGetResultAction200Ok(array $adminResult, array $userResult): string
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        $body = strval($response->getContent());
        self::assertJson($body);

        $data = json_decode($body, true);
        self::assertArrayHasKey('results', $data);
        $ids = array_map(
            static fn (array $item): int => $item[Result::RESULT_ATTR]['id'],
            $data['results']
        );
        self::assertContains($adminResult['id'], $ids);
        self::assertContains($userResult['id'], $ids);

        return (string) $response->getEtag();
    }

    /**
     * Test GET /results 200 Ok (ROLE_USER solo ve sus propios resultados)
     *
     * @param array<string,mixed> $adminResult
     * @param array<string,mixed> $userResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    #[Depends('testPostResultActionAsUser201Created')]
    public function testCGetResultActionAsUser200Ok(array $adminResult, array $userResult): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API,
            [],
            [],
            $this->getUserHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        $data = json_decode(strval($response->getContent()), true);
        self::assertArrayHasKey('results', $data);

        $ids = array_map(
            static fn (array $item): int => $item[Result::RESULT_ATTR]['id'],
            $data['results']
        );
        self::assertContains($userResult['id'], $ids);
        self::assertNotContains($adminResult['id'], $ids);
    }

    /**
     * Test GET /results.json/{sort} 200 Ok
     *
     * @param string $sort
     * @return void
     */
    #[Depends('testCGetResultAction200Ok')]
    #[DataProvider('providerSortFields')]
    public function testCGetResultActionSort200Ok(string $sort): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '.json/' . $sort,
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        $data = json_decode(strval($response->getContent()), true);
        self::assertArrayHasKey('results', $data);
    }

    /**
     * Test HEAD /results 200 Ok
     *
     * @return void
     */
    #[Depends('testCGetResultAction200Ok')]
    public function testCGetResultActionHead200Ok(): void
    {
        self::$client->request(
            Request::METHOD_HEAD,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        self::assertEmpty($response->getContent());
    }

    /**
     * Test GET /results 304 Not Modified
     *
     * @param string $etag
     * @return void
     */
    #[Depends('testCGetResultAction200Ok')]
    public function testCGetResultAction304NotModified(string $etag): void
    {
        $headers = array_merge(
            $this->getAdminHeaders(),
            ['HTTP_If-None-Match' => $etag]
        );
        self::$client->request(Request::METHOD_GET, self::RUTA_API, [], [], $headers);

        self::assertSame(Response::HTTP_NOT_MODIFIED, self::$client->getResponse()->getStatusCode());
    }

    /**
     * Test GET /results/{resultId} 200 Ok (ROLE_ADMIN)
     *
     * @param array<string,mixed> $adminResult
     * @return string ETag header
     */
    #[Depends('testPostResultAction201Created')]
    public function testGetResultAction200Ok(array $adminResult): string
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        $resultAux = json_decode(strval($response->getContent()), true)[Result::RESULT_ATTR];
        self::assertSame($adminResult['id'], $resultAux['id']);

        return (string) $response->getEtag();
    }

    /**
     * Test GET /results/{resultId} 200 Ok (ROLE_ADMIN accediendo a un resultado de otro usuario)
     *
     * @param array<string,mixed> $userResult
     * @return void
     */
    #[Depends('testPostResultActionAsUser201Created')]
    public function testGetResultActionAsAdminOtherUser200Ok(array $userResult): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '/' . $userResult['id'],
            [],
            [],
            $this->getAdminHeaders()
        );

        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
    }

    /**
     * Test GET /results/{resultId} 200 Ok (ROLE_USER accediendo a su propio resultado)
     *
     * @param array<string,mixed> $userResult
     * @return void
     */
    #[Depends('testPostResultActionAsUser201Created')]
    public function testGetResultActionAsOwner200Ok(array $userResult): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '/' . $userResult['id'],
            [],
            [],
            $this->getUserHeaders()
        );

        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
    }

    /**
     * Test HEAD /results/{resultId} 200 Ok
     *
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    public function testGetResultActionHead200Ok(array $adminResult): void
    {
        self::$client->request(
            Request::METHOD_HEAD,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        self::assertEmpty($response->getContent());
    }

    /**
     * Test GET /results/{resultId}.xml 200 Ok
     *
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    public function testGetResultAction200XmlOk(array $adminResult): void
    {
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '/' . $adminResult['id'] . '.xml',
            [],
            [],
            array_merge(
                $this->getAdminHeaders(),
                ['HTTP_ACCEPT' => 'application/xml']
            )
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($response->getEtag());
        self::assertTrue($response->headers->contains('content-type', 'application/xml'));
    }

    /**
     * Test GET /results/{resultId} 304 Not Modified
     *
     * @param array<string,mixed> $adminResult
     * @param string $etag
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    #[Depends('testGetResultAction200Ok')]
    public function testGetResultAction304NotModified(array $adminResult, string $etag): void
    {
        $headers = array_merge(
            $this->getAdminHeaders(),
            ['HTTP_If-None-Match' => $etag]
        );
        self::$client->request(
            Request::METHOD_GET,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            $headers
        );

        self::assertSame(Response::HTTP_NOT_MODIFIED, self::$client->getResponse()->getStatusCode());
    }

    /**
     * Test POST /results 422 Unprocessable Entity
     *
     * @param array<string,mixed> $payload
     * @return void
     */
    #[DataProvider('resultProvider422')]
    public function testPostResultAction422UnprocessableEntity(array $payload): void
    {
        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders(),
            strval(json_encode($payload))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    /**
     * Test POST /results 400 Bad Request (campo user no entero o inexistente)
     *
     * @param mixed $userValue
     * @return void
     */
    #[DataProvider('userFieldProvider400')]
    public function testPostResultAction400BadRequest(mixed $userValue): void
    {
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
            Result::USER_ATTR => $userValue,
        ];
        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getAdminHeaders(),
            strval(json_encode($pData))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_BAD_REQUEST
        );
    }

    /**
     * Test POST /results 403 Forbidden (ROLE_USER intentando crear para otro usuario)
     *
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    public function testPostResultActionAsUserOtherUser403Forbidden(array $adminResult): void
    {
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
            Result::USER_ATTR => $adminResult[Result::USER_ATTR]['id'],
        ];
        self::$client->request(
            Request::METHOD_POST,
            self::RUTA_API,
            [],
            [],
            $this->getUserHeaders(),
            strval(json_encode($pData))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_FORBIDDEN
        );
    }

    /**
     * Test GET/PUT/DELETE /results/{adminResultId} 403 Forbidden para ROLE_USER
     *
     * @param string $method
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    #[DataProvider('providerItemMethods403')]
    public function testResultActionAsOtherUser403Forbidden(string $method, array $adminResult): void
    {
        self::$client->request(
            $method,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            $this->getUserHeaders(),
            strval(json_encode([Result::RESULT_ATTR => 999]))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_FORBIDDEN
        );
    }

    /**
     * Test PUT /results/{userResultId} 403 Forbidden (ROLE_USER intentando reasignar su resultado a otro usuario)
     *
     * @param array<string,mixed> $userResult
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultActionAsUser201Created')]
    #[Depends('testPostResultAction201Created')]
    public function testPutResultActionAsUserChangeOwner403Forbidden(array $userResult, array $adminResult): void
    {
        $etag = $this->fetchItemEtag($userResult['id'], $this->getUserHeaders());
        $pData = [
            Result::USER_ATTR => $adminResult[Result::USER_ATTR]['id'],
        ];
        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $userResult['id'],
            [],
            [],
            array_merge($this->getUserHeaders(), ['HTTP_If-Match' => $etag]),
            strval(json_encode($pData))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_FORBIDDEN
        );
    }

    /**
     * Test PUT /results/{resultId} 412 Precondition Failed (sin If-Match o con ETag inválido)
     *
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    public function testPutResultAction412PreconditionFailed(array $adminResult): void
    {
        // Sin cabecera If-Match
        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            $this->getAdminHeaders(),
            strval(json_encode([Result::RESULT_ATTR => 123]))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_PRECONDITION_FAILED
        );

        // Con If-Match incorrecto
        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            array_merge($this->getAdminHeaders(), ['HTTP_If-Match' => 'etag-invalido']),
            strval(json_encode([Result::RESULT_ATTR => 123]))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_PRECONDITION_FAILED
        );
    }

    /**
     * Test PUT /results/{resultId} 422 Unprocessable Entity
     *
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    #[DataProvider('putProvider422')]
    public function testPutResultAction422UnprocessableEntity(array $payload, array $adminResult): void
    {
        $etag = $this->fetchItemEtag($adminResult['id'], $this->getAdminHeaders());
        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            array_merge($this->getAdminHeaders(), ['HTTP_If-Match' => $etag]),
            strval(json_encode($payload))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    /**
     * Test PUT /results/{resultId} 400 Bad Request (campo user no entero o inexistente)
     *
     * @param mixed $userValue
     * @param array<string,mixed> $adminResult
     * @return void
     */
    #[Depends('testPostResultAction201Created')]
    #[DataProvider('userFieldProvider400')]
    public function testPutResultAction400BadRequest(mixed $userValue, array $adminResult): void
    {
        $etag = $this->fetchItemEtag($adminResult['id'], $this->getAdminHeaders());
        $pData = [
            Result::USER_ATTR => $userValue,
        ];
        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            array_merge($this->getAdminHeaders(), ['HTTP_If-Match' => $etag]),
            strval(json_encode($pData))
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_BAD_REQUEST
        );
    }

    /**
     * Test PUT /results/{resultId} 209 Content Returned
     *
     * @param array<string,mixed> $adminResult
     * @param array<string,mixed> $userResult
     * @return array<string,mixed>
     */
    #[Depends('testPostResultAction201Created')]
    #[Depends('testPostResultActionAsUser201Created')]
    #[Depends('testCGetResultActionAsUser200Ok')]
    #[Depends('testCGetResultActionSort200Ok')]
    #[Depends('testCGetResultActionHead200Ok')]
    #[Depends('testCGetResultAction304NotModified')]
    #[Depends('testGetResultAction304NotModified')]
    #[Depends('testGetResultActionAsAdminOtherUser200Ok')]
    #[Depends('testGetResultActionAsOwner200Ok')]
    #[Depends('testGetResultActionHead200Ok')]
    #[Depends('testGetResultAction200XmlOk')]
    #[Depends('testPostResultActionAsUserOtherUser403Forbidden')]
    #[Depends('testResultActionAsOtherUser403Forbidden')]
    #[Depends('testPutResultActionAsUserChangeOwner403Forbidden')]
    #[Depends('testPutResultAction412PreconditionFailed')]
    #[Depends('testPutResultAction422UnprocessableEntity')]
    #[Depends('testPutResultAction400BadRequest')]
    #[Depends('testPostResultActionAsAdminForUser201Created')]
    public function testPutResultAction209ContentReturned(array $adminResult, array $userResult): array
    {
        $etag = $this->fetchItemEtag($adminResult['id'], $this->getAdminHeaders());
        $pData = [
            Result::RESULT_ATTR => self::$faker->numberBetween(0, 10000),
            Result::USER_ATTR => $userResult[Result::USER_ATTR]['id'],
            Result::TIME_ATTR => '2026-12-20 12:30:00',
        ];

        self::$client->request(
            Request::METHOD_PUT,
            self::RUTA_API . '/' . $adminResult['id'],
            [],
            [],
            array_merge($this->getAdminHeaders(), ['HTTP_If-Match' => $etag]),
            strval(json_encode($pData))
        );
        $response = self::$client->getResponse();

        self::assertSame(209, $response->getStatusCode());
        self::assertJson(strval($response->getContent()));
        $resultAux = json_decode(strval($response->getContent()), true)[Result::RESULT_ATTR];
        self::assertSame($adminResult['id'], $resultAux['id']);
        self::assertSame($pData[Result::RESULT_ATTR], $resultAux[Result::RESULT_ATTR]);
        self::assertSame($pData[Result::USER_ATTR], $resultAux[Result::USER_ATTR]['id']);
        self::assertSame($pData[Result::TIME_ATTR], $resultAux[Result::TIME_ATTR]);

        return $resultAux;
    }

    /**
     * Test DELETE /results/{userResultId} 204 No Content (ROLE_USER borrando su propio resultado)
     *
     * @param array<string,mixed> $userResult
     * @return void
     */
    #[Depends('testPostResultActionAsUser201Created')]
    #[Depends('testPutResultAction209ContentReturned')]
    public function testDeleteResultActionAsOwner204NoContent(array $userResult): void
    {
        self::$client->request(
            Request::METHOD_DELETE,
            self::RUTA_API . '/' . $userResult['id'],
            [],
            [],
            $this->getUserHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertEmpty($response->getContent());
    }

    /**
     * Test DELETE /results/{resultId} 204 No Content (ROLE_ADMIN)
     *
     * @param array<string,mixed> $result
     * @return int resultId eliminado
     */
    #[Depends('testPutResultAction209ContentReturned')]
    public function testDeleteResultAction204NoContent(array $result): int
    {
        self::$client->request(
            Request::METHOD_DELETE,
            self::RUTA_API . '/' . $result['id'],
            [],
            [],
            $this->getAdminHeaders()
        );
        $response = self::$client->getResponse();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertEmpty($response->getContent());

        return intval($result['id']);
    }

    /**
     * Test GET/PUT/DELETE /results/{resultId} 404 Not Found
     *
     * @param string $method
     * @param int $resultId
     * @return void
     */
    #[Depends('testDeleteResultAction204NoContent')]
    #[DataProvider('providerRoutes404')]
    public function testResultStatus404NotFound(string $method, int $resultId): void
    {
        self::$client->request(
            $method,
            self::RUTA_API . '/' . $resultId,
            [],
            [],
            $this->getAdminHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_NOT_FOUND
        );
    }

    /**
     * * * * * * * * * *
     * P R O V I D E R S
     * * * * * * * * * *
     */

    public static function providerRoutes401(): Generator
    {
        yield 'cgetAction401'   => [Request::METHOD_GET,    self::RUTA_API];
        yield 'getAction401'    => [Request::METHOD_GET,    self::RUTA_API . '/1'];
        yield 'postAction401'   => [Request::METHOD_POST,   self::RUTA_API];
        yield 'putAction401'    => [Request::METHOD_PUT,    self::RUTA_API . '/1'];
        yield 'deleteAction401' => [Request::METHOD_DELETE, self::RUTA_API . '/1'];
    }

    public static function providerSortFields(): Generator
    {
        yield 'sort_by_id'     => ['id'];
        yield 'sort_by_result' => ['result'];
        yield 'sort_by_user'   => ['user'];
        yield 'sort_by_time'   => ['time'];
    }

    public static function resultProvider422(): Generator
    {
        yield 'empty_body'    => [[]];
        yield 'null_result'   => [[Result::RESULT_ATTR => null]];
        yield 'string_result' => [[Result::RESULT_ATTR => 'abc']];
        yield 'float_result'  => [[Result::RESULT_ATTR => 12.5]];
        yield 'invalid_time'  => [[Result::RESULT_ATTR => 2026, Result::TIME_ATTR => 'fecha-invalida']];
    }

    public static function putProvider422(): Generator
    {
        yield 'null_result'   => [[Result::RESULT_ATTR => null]];
        yield 'string_result' => [[Result::RESULT_ATTR => 'abc']];
        yield 'float_result'  => [[Result::RESULT_ATTR => 12.5]];
        yield 'invalid_time'  => [[Result::TIME_ATTR => 'fecha-invalida']];
    }

    public static function userFieldProvider400(): Generator
    {
        yield 'non_integer_user'  => ['abc'];
        yield 'non_existent_user' => [999999];
    }

    public static function providerItemMethods403(): Generator
    {
        yield 'getAction403'    => [Request::METHOD_GET];
        yield 'putAction403'    => [Request::METHOD_PUT];
        yield 'deleteAction403' => [Request::METHOD_DELETE];
    }

    public static function providerRoutes404(): Generator
    {
        yield 'getAction404'    => [Request::METHOD_GET];
        yield 'putAction404'    => [Request::METHOD_PUT];
        yield 'deleteAction404' => [Request::METHOD_DELETE];
    }
    private function getEntityManager(): EntityManagerInterface
    {
        /** @var ManagerRegistry $doctrine */
        $doctrine = self::$container->get('doctrine');
        /** @var EntityManagerInterface $em */
        $em = $doctrine->getManager();

        return $em;
    }

    private function getRoleUser(): User
    {
        $user = $this->getEntityManager()
            ->getRepository(User::class)
            ->findOneBy([User::EMAIL_ATTR => self::$role_user[User::EMAIL_ATTR]]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function createTestUser(string $email): User
    {
        $em = $this->getEntityManager();
        $user = new User($email, 'Password123!');
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function createTestResult(int $value, User $user): Result
    {
        $em = $this->getEntityManager();
        $result = new Result($value, $user);
        $em->persist($result);
        $em->flush();

        return $result;
    }

    public function testGetResultsByUserUnauthorized401(): void
    {
        self::$client->request(Request::METHOD_GET, '/api/v1/users/1/results.json');
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNAUTHORIZED
        );
    }

    public function testGetResultsByUserNotFound404(): void
    {
        self::$client->request(
            Request::METHOD_GET,
            '/api/v1/users/999999/results.json',
            [],
            [],
            $this->getAdminHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_NOT_FOUND
        );
    }

    public function testGetResultsByUserForbidden403(): void
    {
        $otherUser = $this->createTestUser('other-get@miw.upm.es');

        self::$client->request(
            Request::METHOD_GET,
            '/api/v1/users/' . $otherUser->getId() . '/results.json',
            [],
            [],
            $this->getUserHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_FORBIDDEN
        );
    }

    #[Depends('testResultStatus404NotFound')]
    public function testGetResultsStats(): void
    {
        // 401 sin token
        self::$client->request(Request::METHOD_GET, '/api/v1/results/stats.json');
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNAUTHORIZED
        );

        $em = $this->getEntityManager();
        $em->createQuery('DELETE FROM App\Entity\Result r')->execute();

        // Caso vacío
        self::$client->request(Request::METHOD_GET, '/api/v1/results/stats.json', [], [], $this->getAdminHeaders());
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        self::assertSame(
            ['count' => 0, 'sum' => 0],
            json_decode((string) self::$client->getResponse()->getContent(), true)
        );

        // Valores [10, 20, 25] para user1 y [100] para otro usuario
        $ownUser = $this->getRoleUser();
        $otherUser = $this->createTestUser('other-stats@miw.upm.es');
        $this->createTestResult(10, $ownUser);
        $this->createTestResult(20, $ownUser);
        $this->createTestResult(25, $ownUser);
        $this->createTestResult(100, $otherUser);

        // ROLE_USER: solo sus 3 resultados (avg = 18.33 mata mutaciones en round)
        self::$client->request(Request::METHOD_GET, '/api/v1/results/stats.json', [], [], $this->getUserHeaders());
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        self::assertSame(
            ['count' => 3, 'sum' => 55, 'min' => 10, 'max' => 25, 'avg' => 18.33],
            json_decode((string) self::$client->getResponse()->getContent(), true)
        );

        // ROLE_ADMIN: estadísticas globales (4 resultados)
        self::$client->request(Request::METHOD_GET, '/api/v1/results/stats.json', [], [], $this->getAdminHeaders());
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        self::assertSame(
            ['count' => 4, 'sum' => 155, 'min' => 10, 'max' => 100, 'avg' => 38.75],
            json_decode((string) self::$client->getResponse()->getContent(), true)
        );

        // HEAD 200 sin cuerpo
        self::$client->request(Request::METHOD_HEAD, '/api/v1/results/stats.json', [], [], $this->getAdminHeaders());
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        self::assertEmpty(self::$client->getResponse()->getContent());

        $em->createQuery('DELETE FROM App\Entity\Result r')->execute();
    }

    #[Depends('testGetResultsStats')]
    public function testGetResultsByUserAndAdminOk200(): void
    {
        $ownUser = $this->getRoleUser();
        $otherUser = $this->createTestUser('other-ok@miw.upm.es');
        $this->createTestResult(10, $ownUser);
        $this->createTestResult(20, $otherUser);

        self::$client->request(
            Request::METHOD_GET,
            '/api/v1/users/' . $ownUser->getId() . '/results.json',
            [],
            [],
            $this->getUserHeaders()
        );
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        $data = json_decode((string) self::$client->getResponse()->getContent(), true);
        self::assertCount(1, $data['results']);

        self::$client->request(
            Request::METHOD_HEAD,
            '/api/v1/users/' . $ownUser->getId() . '/results.json',
            [],
            [],
            $this->getUserHeaders()
        );
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        self::assertEmpty(self::$client->getResponse()->getContent());

        self::$client->request(
            Request::METHOD_GET,
            '/api/v1/users/' . $otherUser->getId() . '/results.json',
            [],
            [],
            $this->getAdminHeaders()
        );
        self::assertSame(Response::HTTP_OK, self::$client->getResponse()->getStatusCode());
        $adminData = json_decode((string) self::$client->getResponse()->getContent(), true);
        self::assertCount(1, $adminData['results']);

        $this->getEntityManager()->createQuery('DELETE FROM App\Entity\Result r')->execute();
    }

    #[Depends('testGetResultsByUserAndAdminOk200')]
    public function testDeleteResultsByUserErrorsAndSuccess(): void
    {
        $ownUser = $this->getRoleUser();
        $otherUser = $this->createTestUser('other-del@miw.upm.es');
        $this->createTestResult(15, $ownUser);
        $this->createTestResult(30, $otherUser);

        // 401 sin token
        self::$client->request(Request::METHOD_DELETE, '/api/v1/users/' . $ownUser->getId() . '/results.json');
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_UNAUTHORIZED
        );

        // 404 usuario inexistente
        self::$client->request(
            Request::METHOD_DELETE,
            '/api/v1/users/999999/results.json',
            [],
            [],
            $this->getAdminHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_NOT_FOUND
        );

        // 403 ROLE_USER intentando borrar los de otro usuario
        self::$client->request(
            Request::METHOD_DELETE,
            '/api/v1/users/' . $otherUser->getId() . '/results.json',
            [],
            [],
            $this->getUserHeaders()
        );
        $this->checkResponseErrorMessage(
            self::$client->getResponse(),
            Response::HTTP_FORBIDDEN
        );

        // 204 ROLE_USER borra solo los suyos
        self::$client->request(
            Request::METHOD_DELETE,
            '/api/v1/users/' . $ownUser->getId() . '/results.json',
            [],
            [],
            $this->getUserHeaders()
        );
        self::assertSame(Response::HTTP_NO_CONTENT, self::$client->getResponse()->getStatusCode());

        // Comprobar que el otro usuario conserva su resultado
        self::$client->request(
            Request::METHOD_GET,
            '/api/v1/users/' . $otherUser->getId() . '/results.json',
            [],
            [],
            $this->getAdminHeaders()
        );
        $otherData = json_decode((string) self::$client->getResponse()->getContent(), true);
        self::assertCount(1, $otherData['results']);

        // 204 ROLE_ADMIN borra los del otro usuario
        self::$client->request(
            Request::METHOD_DELETE,
            '/api/v1/users/' . $otherUser->getId() . '/results.json',
            [],
            [],
            $this->getAdminHeaders()
        );
        self::assertSame(Response::HTTP_NO_CONTENT, self::$client->getResponse()->getStatusCode());
    }
}
