<?php

declare(strict_types=1);

namespace Arara\Exceptions;

/**
 * Exceção base do SDK Arara. Todas as exceções HTTP estendem esta classe.
 *
 * Lê o envelope padrão da API, {"error": {"code", "message", "details"}}, e também os formatos
 * {"error": "texto"}, {"error": "codigo", "message": "..."} e o corpo de 401/403 do filtro de autenticação.
 */
class AraraException extends \Exception
{
    public readonly ?string $errorCode;

    /** @var array<string, mixed> */
    public readonly array $details;

    public readonly ?int $retryAfter;

    /**
     * @param array<string, mixed>|null $response
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly ?array $response = null,
        ?string $message = null,
        ?int $retryAfter = null,
    ) {
        $error = is_array($response['error'] ?? null) ? $response['error'] : [];
        $this->errorCode = is_string($error['code'] ?? null) ? $error['code'] : self::codeFromString($response);
        $this->details = self::extractDetails($error);
        $this->retryAfter = $retryAfter ?? self::retryAfterFromDetails($this->details);

        parent::__construct($message ?? $this->extractMessage($error, $response, $statusCode));
    }

    /**
     * @param array<string, mixed>|null $response
     */
    private static function codeFromString(?array $response): ?string
    {
        $error = $response['error'] ?? null;

        // O corpo do filtro de autenticação traz o nome do status ("Unauthorized"), que não é um código.
        if (! is_string($error) || isset($response['path'])) {
            return null;
        }

        return preg_match('/^[A-Za-z0-9_.\-]+$/', $error) === 1 ? $error : null;
    }

    /**
     * @param array<string, mixed> $details
     */
    private static function retryAfterFromDetails(array $details): ?int
    {
        $seconds = $details['retryAfterSeconds'] ?? null;

        return is_numeric($seconds) ? (int) $seconds : null;
    }

    /**
     * @param array<mixed, mixed> $error
     * @return array<string, mixed>
     */
    private static function extractDetails(array $error): array
    {
        $details = $error['details'] ?? null;

        if (! is_array($details)) {
            return [];
        }

        $normalized = [];
        foreach ($details as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    /**
     * @param array<mixed, mixed> $error
     * @param array<string, mixed>|null $response
     */
    private function extractMessage(array $error, ?array $response, int $statusCode): string
    {
        if (is_string($error['message'] ?? null)) {
            return $error['message'];
        }

        if (is_string($response['message'] ?? null)) {
            return $response['message'];
        }

        if (is_string($response['error'] ?? null)) {
            return $response['error'];
        }

        return "HTTP {$statusCode}";
    }
}
