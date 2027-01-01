<?php

declare(strict_types=1);

namespace App\Traits;

use App\Services\NNTP\NNTPService;

/**
 * Connects a caller-built NNTPService and reports a failed connection.
 *
 * The trait never builds the NNTPService itself, so each command keeps its
 * own construction (and any container seam its tests rely on).
 */
trait ConnectsToUsenet
{
    /**
     * Connect and return null on success, or the error message on failure.
     */
    protected function usenetConnectError(NNTPService $nntp): ?string
    {
        $connectResult = $nntp->doConnect();

        if ($connectResult === true) {
            return null;
        }

        $errorMessage = 'Unable to connect to usenet.';
        if (NNTPService::isError($connectResult)) {
            $errorMessage .= ' Error: '.$connectResult->getMessage();
        }

        return $errorMessage;
    }

    /**
     * Connect and return the same service, or throw when the connection fails.
     *
     * @throws \Exception If unable to connect to usenet
     */
    protected function connectUsenet(NNTPService $nntp): NNTPService
    {
        $message = $this->usenetConnectError($nntp);

        if ($message !== null) {
            throw new \Exception($message);
        }

        return $nntp;
    }
}
