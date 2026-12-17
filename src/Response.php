<?php
declare(strict_types=1);

namespace TanaBus;

final class Response
{
    public function __construct(
        public readonly mixed $data = null,
        public readonly int $status = 200,
        public readonly string $cache = 'no-store'
    ) {
    }

    public static function created(mixed $data): self
    {
        return new self($data, 201);
    }

    /** Réponse publique pouvant être mise en cache par le navigateur (données de lignes/arrêts). */
    public static function cached(mixed $data, int $seconds = 300): self
    {
        return new self($data, 200, 'public, max-age=' . $seconds);
    }

    public function send(): void
    {
        self::sendJson($this->status, ['data' => $this->data], $this->cache);
    }

    public static function error(int $status, string $code, string $message): void
    {
        self::sendJson($status, ['error' => ['code' => $code, 'message' => $message]], 'no-store');
    }

    private static function sendJson(int $status, array $payload, string $cache): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . $cache);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
