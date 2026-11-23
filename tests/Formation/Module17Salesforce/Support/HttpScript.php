<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Faux serveur HTTP de test : sert les réponses préparées dans l'ordre et enregistre chaque requête.
 * Aucun accès réseau : tout passe par MockHttpClient.
 */
final class HttpScript
{
    /** @var list<array{method: string, url: string, headers: list<string>, body: string, maxRedirects: mixed}> */
    public array $requests = [];

    /** @var list<ResponseInterface|\Throwable> */
    private array $queue;

    public function __construct(ResponseInterface|\Throwable ...$responses)
    {
        $this->queue = array_values($responses);
    }

    public static function tokenResponse(string $accessToken = 'access-token-1', string $instanceUrl = 'https://acme.my.salesforce.com'): JsonMockResponse
    {
        return new JsonMockResponse(['access_token' => $accessToken, 'instance_url' => $instanceUrl, 'token_type' => 'Bearer']);
    }

    public function client(): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options): ResponseInterface {
            $headers = [];
            foreach (is_array($options['headers'] ?? null) ? $options['headers'] : [] as $header) {
                if (is_string($header)) {
                    $headers[] = $header;
                }
            }

            $body = $options['body'] ?? '';

            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => is_string($body) ? $body : '', 'maxRedirects' => $options['max_redirects'] ?? null];

            $next = array_shift($this->queue);
            if (null === $next) {
                throw new \LogicException('Aucune réponse préparée pour cette requête.');
            }
            if ($next instanceof \Throwable) {
                throw $next;
            }

            return $next;
        });
    }

    public function headerOf(int $requestIndex, string $name): ?string
    {
        $prefix = strtolower($name) . ': ';
        foreach ($this->requests[$requestIndex]['headers'] ?? [] as $header) {
            if (str_starts_with(strtolower($header), $prefix)) {
                return substr($header, strlen($prefix));
            }
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    public function jsonBodyOf(int $requestIndex): array
    {
        $decoded = json_decode($this->requests[$requestIndex]['body'], true, 512, \JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int|string, mixed>
     */
    public function formBodyOf(int $requestIndex): array
    {
        parse_str($this->requests[$requestIndex]['body'], $parsed);

        return $parsed;
    }
}
