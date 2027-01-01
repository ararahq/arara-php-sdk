<?php

declare(strict_types=1);

namespace Arara\Exceptions;

/**
 * HTTP 401: chave inválida, revogada, expirada ou IP fora da lista permitida.
 */
final class AuthenticationException extends AraraException
{
    public const DEFAULT_STATUS = 401;

    /**
     * @param array<string, mixed>|null $response
     */
    public function __construct(?array $response = null, int $statusCode = self::DEFAULT_STATUS)
    {
        parent::__construct($statusCode, $response);
    }
}
