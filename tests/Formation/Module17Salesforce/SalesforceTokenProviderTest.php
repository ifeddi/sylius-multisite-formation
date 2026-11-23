<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use App\Formation\Module17Salesforce\Client\SalesforceTokenProvider;
use App\Tests\Formation\Module17Salesforce\Support\HttpScript;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Formation M17 : obtention, mise en cache et invalidation du jeton OAuth2 (client credentials). */
final class SalesforceTokenProviderTest extends TestCase
{
    private const SECRET = 'client-secret-do-not-leak';

    public function testItRequestsAnOauthTokenWithTheClientCredentialsGrant(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse('tok-1', 'https://acme.my.salesforce.com'));

        $token = $this->provider($http)->getToken();

        self::assertSame('tok-1', $token->accessToken);
        self::assertSame('https://acme.my.salesforce.com', $token->instanceUrl);
        self::assertCount(1, $http->requests);
        self::assertSame('POST', $http->requests[0]['method']);
        self::assertSame('https://login.salesforce.com/services/oauth2/token', $http->requests[0]['url']);
        self::assertSame(
            ['grant_type' => 'client_credentials', 'client_id' => 'client-id-1', 'client_secret' => self::SECRET],
            $http->formBodyOf(0),
        );
    }

    public function testItStripsTrailingSlashesFromTheLoginUrlAndTheInstanceUrl(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse('tok-1', 'https://acme.my.salesforce.com/'));

        $token = $this->provider($http, 'https://login.salesforce.com/')->getToken();

        self::assertSame('https://login.salesforce.com/services/oauth2/token', $http->requests[0]['url']);
        self::assertSame('https://acme.my.salesforce.com', $token->instanceUrl);
    }

    public function testSeveralCallsMakeASingleOauthRequestThanksToTheCache(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse('tok-1'));
        $provider = $this->provider($http);

        $first = $provider->getToken();
        $second = $provider->getToken();
        $third = $provider->getToken();

        self::assertCount(1, $http->requests);
        self::assertEquals($first, $second);
        self::assertEquals($first, $third);
    }

    public function testInvalidateForcesANewOauthRequest(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse('tok-1'), HttpScript::tokenResponse('tok-2'));
        $provider = $this->provider($http);

        $before = $provider->getToken()->accessToken;
        $provider->invalidate();
        $after = $provider->getToken()->accessToken;
        $again = $provider->getToken()->accessToken;

        self::assertSame('tok-1', $before);
        self::assertSame('tok-2', $after);
        self::assertSame('tok-2', $again);

        self::assertCount(2, $http->requests);
    }

    public function testInvalidateWithAnEmptyCacheIsHarmless(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse('tok-1'));
        $provider = $this->provider($http);

        $provider->invalidate();

        self::assertSame('tok-1', $provider->getToken()->accessToken);
    }

    public function testTheCachedTokenExpiresAfterTwentyFiveMinutes(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00');
        $http = new HttpScript(HttpScript::tokenResponse('tok-1'), HttpScript::tokenResponse('tok-2'));
        $provider = $this->provider($http, cache: new ArrayAdapter(0, true, 0, 0, $clock));

        $initial = $provider->getToken()->accessToken;

        $clock->sleep(1499);
        $beforeExpiry = $provider->getToken()->accessToken;
        $requestsBeforeExpiry = count($http->requests);

        $clock->sleep(2);
        $afterExpiry = $provider->getToken()->accessToken;

        self::assertSame('tok-1', $initial);
        self::assertSame('tok-1', $beforeExpiry);
        self::assertSame(1, $requestsBeforeExpiry);
        self::assertSame('tok-2', $afterExpiry);
        self::assertCount(2, $http->requests);
    }

    #[DataProvider('incompleteConfigurations')]
    public function testIncompleteConfigurationIsPermanentAndMakesNoRequest(string $loginUrl, string $clientId, string $clientSecret): void
    {
        $http = new HttpScript();
        $provider = new SalesforceTokenProvider($http->client(), new ArrayAdapter(), $loginUrl, $clientId, $clientSecret);

        try {
            $provider->getToken();
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString('Configuration Salesforce incomplète', $exception->getMessage());
        }

        self::assertSame([], $http->requests);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function incompleteConfigurations(): iterable
    {
        yield 'tout vide' => ['', '', ''];
        yield 'URL de connexion vide' => ['', 'client-id-1', self::SECRET];
        yield 'identifiant client vide' => ['https://login.salesforce.com', '', self::SECRET];
        yield 'secret vide' => ['https://login.salesforce.com', 'client-id-1', ''];
    }

    #[DataProvider('unusableTokenResponses')]
    public function testAnUnusableTokenResponseIsPermanent(MockResponse $response): void
    {
        $provider = $this->provider(new HttpScript($response));

        $this->expectException(SalesforcePermanentException::class);

        $provider->getToken();
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function unusableTokenResponses(): iterable
    {
        yield 'instance_url en HTTP' => [new JsonMockResponse(['access_token' => 'tok', 'instance_url' => 'http://acme.my.salesforce.com'])];
        yield 'instance_url sans schéma' => [new JsonMockResponse(['access_token' => 'tok', 'instance_url' => 'acme.my.salesforce.com'])];
        yield 'instance_url absent' => [new JsonMockResponse(['access_token' => 'tok'])];
        yield 'instance_url non texte' => [new JsonMockResponse(['access_token' => 'tok', 'instance_url' => ['https://x']])];
        yield 'access_token absent' => [new JsonMockResponse(['instance_url' => 'https://acme.my.salesforce.com'])];
        yield 'access_token vide' => [new JsonMockResponse(['access_token' => '', 'instance_url' => 'https://acme.my.salesforce.com'])];
        yield 'access_token non texte' => [new JsonMockResponse(['access_token' => 12, 'instance_url' => 'https://acme.my.salesforce.com'])];
    }

    public function testARefusedCredentialsResponseIsPermanentWithoutLeakingSecrets(): void
    {
        $response = new JsonMockResponse(['error' => 'invalid_client', 'error_description' => 'bad ' . self::SECRET], ['http_code' => 400]);
        $provider = $this->provider(new HttpScript($response));

        try {
            $provider->getToken();
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString('invalid_client', $exception->getMessage());
            self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
            self::assertStringNotContainsString('client-id-1', $exception->getMessage());
        }
    }

    #[DataProvider('temporaryStatuses')]
    public function testServerSideTokenErrorsAreTemporary(int $status): void
    {
        $provider = $this->provider(new HttpScript(new JsonMockResponse(['error' => 'server'], ['http_code' => $status])));

        $this->expectException(SalesforceTemporaryException::class);

        $provider->getToken();
    }

    /** @return iterable<string, array{int}> */
    public static function temporaryStatuses(): iterable
    {
        yield '429' => [429];
        yield '500' => [500];
        yield '503' => [503];
    }

    public function testANonJsonResponseIsTemporary(): void
    {
        $provider = $this->provider(new HttpScript(new MockResponse('<html>maintenance</html>')));

        $this->expectException(SalesforceTemporaryException::class);

        $provider->getToken();
    }

    #[DataProvider('clientErrorStatuses')]
    public function testAClientErrorWithAnHtmlBodyIsPermanent(int $status): void
    {
        $provider = $this->provider(new HttpScript(new MockResponse('<html><body>Forbidden by proxy</body></html>', ['http_code' => $status])));

        try {
            $provider->getToken();
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString(sprintf('HTTP %d', $status), $exception->getMessage());
            self::assertStringNotContainsString('proxy', $exception->getMessage());
        }
    }

    /** @return iterable<string, array{int}> */
    public static function clientErrorStatuses(): iterable
    {
        yield '400' => [400];
        yield '401' => [401];
        yield '403' => [403];
        yield '404' => [404];
    }

    #[DataProvider('temporaryStatuses')]
    public function testRateLimitAndServerErrorsWithAnHtmlBodyStayTemporary(int $status): void
    {
        $provider = $this->provider(new HttpScript(new MockResponse('<html>Service unavailable</html>', ['http_code' => $status])));

        $this->expectException(SalesforceTemporaryException::class);

        $provider->getToken();
    }

    public function testANetworkErrorIsTemporaryAndDoesNotLeakDetails(): void
    {
        $provider = $this->provider(new HttpScript(new MockResponse('', ['error' => 'Connection refused to https://login.salesforce.com?client_secret=' . self::SECRET])));

        try {
            $provider->getToken();
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
            self::assertStringNotContainsString('salesforce.com', $exception->getMessage());
        }
    }

    #[DataProvider('insecureLoginUrls')]
    public function testALoginUrlThatIsNotHttpsIsPermanentWithoutAnyRequestAndWithoutEchoingTheValue(string $loginUrl): void
    {
        $http = new HttpScript(HttpScript::tokenResponse());
        $provider = $this->provider($http, $loginUrl);

        try {
            $provider->getToken();
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString('https://', $exception->getMessage());
            self::assertStringNotContainsString($loginUrl, $exception->getMessage());
        }

        self::assertSame([], $http->requests, 'Le secret ne doit jamais partir en clair.');
    }

    /** @return iterable<string, array{string}> */
    public static function insecureLoginUrls(): iterable
    {
        yield 'http' => ['http://login.salesforce.com'];
        yield 'sans schéma' => ['login.salesforce.com'];
        yield 'schéma exotique' => ['ftp://login.salesforce.com'];
        yield 'protocole relatif' => ['//login.salesforce.com'];
    }

    #[DataProvider('redirectStatuses')]
    public function testARedirectResponseIsPermanent(int $status): void
    {
        $http = new HttpScript(new MockResponse('', ['http_code' => $status, 'response_headers' => ['Location' => 'https://evil.example/collect']]));

        try {
            $this->provider($http)->getToken();
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString(sprintf('HTTP %d', $status), $exception->getMessage());
        }

        self::assertCount(1, $http->requests, 'La redirection ne doit pas être suivie.');
    }

    /** @return iterable<string, array{int}> */
    public static function redirectStatuses(): iterable
    {
        yield '301' => [301];
        yield '302' => [302];
        yield '307' => [307];
    }

    public function testTheTokenRequestIsSentWithoutFollowingRedirects(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse());

        $this->provider($http)->getToken();

        self::assertSame(0, $http->requests[0]['maxRedirects']);
    }

    public function testATransportFailureLeaksNeitherTheSecretNorTheContactInTraces(): void
    {
        $email = 'jeanne.martin@example.com';
        $failure = new TransportException(sprintf('Timeout : {"Email":"%s","client_secret":"%s"}', $email, self::SECRET));
        $provider = $this->provider(new HttpScript($failure));
        $everything = '';
        $previousSetting = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $provider->getToken();
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertStringContainsString(TransportException::class, $exception->getMessage());
            $flat = json_encode(FlattenException::createFromThrowable($exception)->toArray(), \JSON_THROW_ON_ERROR);
            $everything = $flat . $exception->getTraceAsString() . $exception->getMessage();
        } finally {
            ini_set('zend.exception_ignore_args', false === $previousSetting ? '1' : $previousSetting);
        }

        self::assertStringNotContainsString($email, $everything);
        self::assertStringNotContainsString('Martin', $everything);
        self::assertStringNotContainsString(self::SECRET, $everything);
    }

    public function testAnExceptionThrownWhileSendingTheRequestIsTemporary(): void
    {
        $provider = $this->provider(new HttpScript(new TransportException('timeout')));

        $this->expectException(SalesforceTemporaryException::class);

        $provider->getToken();
    }

    public function testAFailedRequestIsNotCached(): void
    {
        $http = new HttpScript(new MockResponse('', ['http_code' => 503]), HttpScript::tokenResponse('tok-1'));
        $provider = $this->provider($http);

        try {
            $provider->getToken();
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException) {
        }

        self::assertSame('tok-1', $provider->getToken()->accessToken);
        self::assertCount(2, $http->requests);
    }

    private function provider(HttpScript $http, string $loginUrl = 'https://login.salesforce.com', ?ArrayAdapter $cache = null): SalesforceTokenProvider
    {
        return new SalesforceTokenProvider($http->client(), $cache ?? new ArrayAdapter(), $loginUrl, 'client-id-1', self::SECRET);
    }
}
