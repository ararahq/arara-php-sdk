<?php

declare(strict_types=1);

namespace Arara\Http;

use Arara\Config;
use Arara\Support\IdempotencyKey;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Política de retry do SDK: reenvia em erro de conexão, 5xx e 429,
 * com backoff exponencial e respeito ao header Retry-After.
 *
 * Não repete quando a API pede para esperar mais que MAX_RETRY_AFTER_SECONDS (limites diários podem pedir
 * horas: a exceção sai na hora, com `retryAfter`) nem na recusa de frequência de marketing.
 *
 * POST e PATCH só são repetidos quando a request carrega Idempotency-Key:
 * sem ela, um retry depois do aceite duplicaria o envio (e a cobrança).
 */
final class RetryPolicy
{
    private const MILLISECONDS_PER_SECOND = 1000;

    private const HTTP_TOO_MANY_REQUESTS = 429;

    private const HTTP_INTERNAL_SERVER_ERROR = 500;

    public const MAX_RETRY_AFTER_SECONDS = 60;

    private const NEVER_RETRIED_CODES = ['MARKETING_FREQUENCY_EXCEEDED'];

    private const NON_IDEMPOTENT_METHODS = ['POST', 'PATCH'];

    public static function decider(Config $config): callable
    {
        return static function (
            int $retries,
            RequestInterface $request,
            ?ResponseInterface $response = null,
            ?\Throwable $exception = null,
        ) use ($config): bool {
            if ($retries >= $config->retryTimes) {
                return false;
            }

            if (! self::isSafeToRepeat($request)) {
                return false;
            }

            if ($exception instanceof ConnectException) {
                return true;
            }

            return $response !== null
                && self::isRetryableStatus($response->getStatusCode())
                && ! self::asksToGiveUp($response);
        };
    }

    public static function delay(Config $config): callable
    {
        return static function (int $retries, ?ResponseInterface $response = null) use ($config): int {
            $retryAfter = $response?->getHeaderLine('Retry-After');

            if (is_numeric($retryAfter)) {
                return (int) $retryAfter * self::MILLISECONDS_PER_SECOND;
            }

            return $config->retryDelayMs * (2 ** max(0, $retries - 1));
        };
    }

    private static function asksToGiveUp(ResponseInterface $response): bool
    {
        $retryAfter = $response->getHeaderLine('Retry-After');

        if (is_numeric($retryAfter) && (int) $retryAfter > self::MAX_RETRY_AFTER_SECONDS) {
            return true;
        }

        $body = $response->getBody();
        $decoded = json_decode((string) $body, true);

        if ($body->isSeekable()) {
            $body->rewind();
        }

        $error = is_array($decoded) ? ($decoded['error'] ?? null) : null;

        return is_array($error) && in_array($error['code'] ?? null, self::NEVER_RETRIED_CODES, true);
    }

    private static function isSafeToRepeat(RequestInterface $request): bool
    {
        if (! in_array(strtoupper($request->getMethod()), self::NON_IDEMPOTENT_METHODS, true)) {
            return true;
        }

        return trim($request->getHeaderLine(IdempotencyKey::HEADER)) !== '';
    }

    private static function isRetryableStatus(int $statusCode): bool
    {
        return $statusCode === self::HTTP_TOO_MANY_REQUESTS
            || $statusCode >= self::HTTP_INTERNAL_SERVER_ERROR;
    }
}
