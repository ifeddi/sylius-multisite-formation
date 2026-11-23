<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Formation M17 : obtient et met en cache le jeton OAuth2 Salesforce (flux « client credentials »).
 *
 * Source : documentation Salesforce « Connect REST API, Step Three: Connect Using OAuth » et le blog
 * « Using the client credentials flow for easier API authentication » (developer.salesforce.com).
 * POST {SALESFORCE_LOGIN_URL}/services/oauth2/token, corps de formulaire grant_type=client_credentials,
 * client_id, client_secret ; la réponse JSON donne access_token et instance_url.
 *
 * Le champ expires_in n'est pas utilisé : durée de cache fixe, et le client invalide le jeton sur une réponse 401.
 */
final class SalesforceTokenProvider
{
    /** Durée de mise en cache du jeton : 25 minutes. */
    private const TOKEN_TTL_SECONDS = 1500;

    private const CACHE_KEY = 'access_token';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(service: 'cache.salesforce_token')]
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(SALESFORCE_LOGIN_URL)%')]
        private readonly string $loginUrl,
        #[Autowire('%env(SALESFORCE_CLIENT_ID)%')]
        private readonly string $clientId,
        #[Autowire('%env(SALESFORCE_CLIENT_SECRET)%')]
        #[\SensitiveParameter]
        private readonly string $clientSecret,
    ) {
    }

    /**
     * @throws SalesforceTemporaryException
     * @throws SalesforcePermanentException
     */
    public function getToken(): SalesforceToken
    {
        try {
            $item = $this->cache->getItem(self::CACHE_KEY);
        } catch (InvalidArgumentException $exception) {
            throw new SalesforcePermanentException('Clé de cache du jeton Salesforce invalide.', 0, $exception);
        }

        $cached = $item->get();
        if ($item->isHit() && is_array($cached)) {
            $accessToken = $cached['access_token'] ?? null;
            $instanceUrl = $cached['instance_url'] ?? null;

            if (is_string($accessToken) && is_string($instanceUrl)) {
                return new SalesforceToken($accessToken, $instanceUrl);
            }
        }

        $token = $this->requestToken();

        $item->set(['access_token' => $token->accessToken, 'instance_url' => $token->instanceUrl]);
        $item->expiresAfter(self::TOKEN_TTL_SECONDS);
        $this->cache->save($item);

        return $token;
    }

    /**
     * Oublie le jeton en cache (à appeler sur une réponse 401).
     */
    public function invalidate(): void
    {
        $this->cache->deleteItem(self::CACHE_KEY);
    }

    private function requestToken(): SalesforceToken
    {
        if ('' === $this->loginUrl || '' === $this->clientId || '' === $this->clientSecret) {
            throw new SalesforcePermanentException('Configuration Salesforce incomplète (SALESFORCE_LOGIN_URL, SALESFORCE_CLIENT_ID, SALESFORCE_CLIENT_SECRET).');
        }

        // Le client_secret part dans le corps : HTTPS obligatoire (la valeur de l'URL n'est pas reprise dans le message).
        if (!str_starts_with($this->loginUrl, 'https://')) {
            throw new SalesforcePermanentException('SALESFORCE_LOGIN_URL doit commencer par https://.');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->loginUrl, '/') . '/services/oauth2/token', [
                'body' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                ],
                // Pas de redirection : le corps contient client_secret. Une réponse 3xx est une erreur permanente.
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 30,
            ]);

            $status = $response->getStatusCode();

            // Le code HTTP est examiné AVANT le corps : un 4xx (hors 429) dont le corps n'est pas du JSON
            // (page HTML d'un proxy, par exemple) reste une erreur permanente.
            if ($status >= 500 || 429 === $status) {
                throw new SalesforceTemporaryException(sprintf('Salesforce a répondu HTTP %d à la demande de jeton.', $status));
            }

            if (200 !== $status) {
                $error = $this->readErrorCode($response);

                throw new SalesforcePermanentException(sprintf('Demande de jeton Salesforce refusée : HTTP %d, erreur « %s ».', $status, $error));
            }

            $data = $response->toArray(false);
        } catch (ExceptionInterface $exception) {
            // Réseau, délai dépassé ou réponse 200 non JSON. L'exception d'origine n'est NI reprise en « previous » NI son
            // message : FlattenException (trace stockée dans le transport d'échec) suit les « previous » et copie les
            // arguments des frames de symfony/http-client (options de la requête : corps avec client_secret), qu'on ne
            // peut pas masquer. Seule sa classe est conservée comme diagnostic.
            throw new SalesforceTemporaryException(sprintf('Échec de la requête de jeton Salesforce (réseau ou réponse illisible : %s).', $exception::class));
        }

        $accessToken = $data['access_token'] ?? null;
        $instanceUrl = $data['instance_url'] ?? null;
        if (!is_string($accessToken) || '' === $accessToken || !is_string($instanceUrl) || !str_starts_with($instanceUrl, 'https://')) {
            throw new SalesforcePermanentException('Réponse de jeton Salesforce inexploitable (access_token ou instance_url absent ou instance_url non HTTPS).');
        }

        return new SalesforceToken($accessToken, rtrim($instanceUrl, '/'));
    }

    /**
     * Code d'erreur OAuth2 d'une réponse de refus ; « inconnue » si le corps n'est pas du JSON exploitable.
     */
    private function readErrorCode(ResponseInterface $response): string
    {
        try {
            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            return 'inconnue';
        }

        return is_string($data['error'] ?? null) ? $data['error'] : 'inconnue';
    }
}
