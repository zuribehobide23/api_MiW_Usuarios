<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\{Request, Response};

/**
 * Interface ApiUserResultsInterface
 *
 * @package App\Controller
 */
interface ApiUserResultsInterface
{
    public final const string RUTA_API = '/api/v1/users';

    /**
     * **CGET** Action
     *
     * Summary: Retrieves all results for a specific user.
     *
     * @param int $userId User id
     */
    public function getResultsByUserAction(Request $request, int $userId): Response;

    /**
     * **DELETE** Action
     *
     * Summary: Deletes all results for a specific user.
     *
     * @param int $userId User id
     */
    public function deleteResultsByUserAction(Request $request, int $userId): Response;
}
