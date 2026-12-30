<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use GuzzleHttp\Promise\PromiseInterface;
use RuntimeException;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Throwable;

/**
 * Sends several requests at the same time, to one service or many.
 *
 * Each follows its connector's own rules, as if sent alone: Saloon leaves
 * retries, the token renewal and the 429 handling out of asynchronous
 * requests, so they are applied here to each one that failed.
 */
final class ConcurrentRequests
{
    /**
     * The outcome of each request under its own key: the response, or what
     * it failed with. One failure never hides the other answers.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, array{Connector, Request}>  $requests
     * @return array<TKey, Response|Throwable>
     */
    public static function send(array $requests): array
    {
        // All of them start with the first wait: they share one sender.
        $promises = array_map(
            static fn (array $request): PromiseInterface => $request[0]->sendAsync($request[1]),
            $requests,
        );
        $outcomes = [];

        foreach ($requests as $key => [$connector, $request]) {
            try {
                $outcomes[$key] = self::response($connector, $request, $promises[$key]);
            } catch (Throwable $exception) {
                $outcomes[$key] = $exception;
            }
        }

        return $outcomes;
    }

    /**
     * @throws Throwable what the request failed with
     */
    private static function response(Connector $connector, Request $request, PromiseInterface $promise): Response
    {
        try {
            $response = $promise->wait();
        } catch (Throwable $failure) {
            return self::again($connector, $request, $failure);
        }

        if (! $response instanceof Response) {
            throw new RuntimeException('The request ended without an answer.');
        }

        // Saloon drops what the response middleware throws, so a redirect
        // still arrives here as a response.
        return $response->throw();
    }

    /**
     * @throws Throwable the failure, when the request is not to be sent again
     */
    private static function again(Connector $connector, Request $request, Throwable $failure): Response
    {
        if ($failure instanceof FatalRequestException) {
            $failure->getPendingRequest()->executeFatalPipeline($failure);
        }

        if ($failure instanceof RequestException) {
            try {
                $failure->getPendingRequest()->executeResponsePipeline($failure->getResponse());
            } catch (RequestException) {
                // The failure itself again.
            }

            if ($connector->renewsTokenAfter($failure)) {
                return $connector->send($request);
            }
        }

        $tries = $request->tries ?? $connector->tries ?? 1;

        if ($tries > 1 && ($failure instanceof RequestException || $failure instanceof FatalRequestException) && $connector->handleRetry($failure, $request)) {
            $rest = clone $request;
            $rest->tries = $tries - 1;

            return $connector->send($rest);
        }

        throw $failure;
    }
}
