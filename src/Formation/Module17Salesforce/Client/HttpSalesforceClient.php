<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Formation M17 : client HTTP de l'API REST Salesforce.
 *
 * Upsert : PATCH {instance_url}/services/data/{version}/sobjects/{sobject}/{champ}/{id} avec un corps JSON.
 * Source : « Upsert Records Using sObject Rows by External ID » (developer.salesforce.com, guide api_rest).
 * Succès : 200, 201 ou 204. L'identifiant externe est l'id Sylius numérique (jamais l'e-mail).
 *
 * Journalisation : type d'objet, identifiant externe et code HTTP uniquement (ni jeton, ni secret, ni donnée personnelle).
 */
final class HttpSalesforceClient implements SalesforceClientInterface
{
    private const ERROR_DUPLICATE_VALUE = 'DUPLICATE_VALUE';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SalesforceTokenProvider $tokenProvider,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(SALESFORCE_API_VERSION)%')]
        private readonly string $apiVersion,
    ) {
    }

    public function upsert(string $sobject, string $externalIdField, string $externalId, #[\SensitiveParameter] array $fields): void
    {
        $status = $this->send($this->tokenProvider->getToken(), $sobject, $externalIdField, $externalId, $fields, $errorCode);

        if (401 === $status) {
            // Jeton expiré ou révoqué : on l'oublie et on refait UNE tentative avec un nouveau jeton.
            $this->logger->info('Salesforce : jeton refusé (401), nouvelle tentative avec un jeton neuf.', [
                'sobject' => $sobject,
                'external_id' => $externalId,
            ]);
            $this->tokenProvider->invalidate();
            $status = $this->send($this->tokenProvider->getToken(), $sobject, $externalIdField, $externalId, $fields, $errorCode);
        }

        if (in_array($status, [200, 201, 204], true)) {
            $this->logger->info('Salesforce : upsert réussi.', [
                'sobject' => $sobject,
                'external_id' => $externalId,
                'http_status' => $status,
            ]);

            return;
        }

        $this->logger->warning('Salesforce : upsert en échec.', [
            'sobject' => $sobject,
            'external_id' => $externalId,
            'http_status' => $status,
            'error_code' => $errorCode,
        ]);

        $message = sprintf('Upsert Salesforce %s %s : HTTP %d%s.', $sobject, $externalId, $status, null !== $errorCode ? sprintf(' (%s)', $errorCode) : '');

        // DUPLICATE_VALUE : deux upserts simultanés sur le même identifiant externe se disputent la création ;
        // le rejeu retombe sur une mise à jour, donc l'erreur est temporaire.
        if ($status >= 500 || 429 === $status || self::ERROR_DUPLICATE_VALUE === $errorCode) {
            throw new SalesforceTemporaryException($message);
        }

        throw new SalesforcePermanentException($message);
    }

    /**
     * @param array<string, string|float|int|bool|null> $fields
     *
     * @return int code HTTP de la réponse
     *
     * @throws SalesforceTemporaryException en cas d'erreur réseau
     */
    private function send(SalesforceToken $token, string $sobject, string $externalIdField, string $externalId, #[\SensitiveParameter] array $fields, ?string &$errorCode): int
    {
        $errorCode = null;

        $url = sprintf(
            '%s/services/data/%s/sobjects/%s/%s/%s',
            $token->instanceUrl,
            rawurlencode($this->apiVersion),
            rawurlencode($sobject),
            rawurlencode($externalIdField),
            rawurlencode($externalId),
        );

        try {
            $response = $this->httpClient->request('PATCH', $url, [
                'auth_bearer' => $token->accessToken,
                'json' => $fields,
                // Pas de redirection : le jeton d'accès et les données ne doivent partir que vers instance_url.
                // Une réponse 3xx est donc une erreur permanente.
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 30,
            ]);

            $status = $response->getStatusCode();

            if ($status >= 400) {
                $errorCode = $this->extractErrorCode($response->getContent(false));
            }
        } catch (ExceptionInterface $exception) {
            // L'exception d'origine n'est NI reprise en « previous » NI son message : FlattenException (trace stockée dans
            // le transport d'échec) suit les « previous » et copie les arguments des frames de symfony/http-client
            // (options de la requête : corps JSON avec nom, e-mail, téléphone), qu'on ne peut pas masquer.
            // Seule sa classe est conservée comme diagnostic.
            throw new SalesforceTemporaryException(sprintf('Échec réseau lors de l\'upsert Salesforce %s %s (%s).', $sobject, $externalId, $exception::class));
        }

        return $status;
    }

    /**
     * Salesforce renvoie une liste de {message, errorCode} : seul le code d'erreur est conservé, car le message
     * peut citer des valeurs de champs (donnée personnelle).
     */
    private function extractErrorCode(string $body): ?string
    {
        try {
            $decoded = json_decode($body, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        $first = is_array($decoded) ? ($decoded[0] ?? null) : null;
        $code = is_array($first) ? ($first['errorCode'] ?? null) : null;

        return is_string($code) ? $code : null;
    }
}
