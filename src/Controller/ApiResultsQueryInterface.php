<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\{Request, Response};

/**
 * Interface ApiResultsQueryInterface
 *
 * @package App\Controller
 */
interface ApiResultsQueryInterface
{
    public final const string RUTA_API = '/api/v1/results';

    /**
     * **CGET** Action
     *
     * Summary: Retrieves the collection of Result resources.
     * _Notes_: Returns all results from the system that the user has access to.
     */
    public function cgetAction(Request $request): Response;

    /**
     * **GET** Action
     *
     * Summary: Retrieves a Result resource based on a single ID.
     * _Notes_: Returns the result identified by <code>resultId</code>.
     *
     * @param int $resultId Result id
     */
    public function getAction(Request $request, int $resultId): Response;

    /**
     * **OPTIONS** Action
     *
     * Summary: Provides the list of HTTP supported methods
     * _Notes_: Return an <code>Allow</code> header with a list of HTTP supported methods.
     *
     * @param int|null $resultId Result id
     */
    public function optionsAction(?int $resultId): Response;

    /**
     * Summary: Returns statistics for accessible results.
     */
    public function statsAction(Request $request): Response;
}
