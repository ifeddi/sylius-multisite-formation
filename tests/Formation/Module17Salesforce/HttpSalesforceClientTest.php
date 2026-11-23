<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use App\Formation\Module17Salesforce\Client\HttpSalesforceClient;
use App\Formation\Module17Salesforce\Client\SalesforceTokenProvider;
use App\Tests\Formation\Module17Salesforce\Support\HttpScript;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Formation M17 : upsert HTTP par identifiant externe (URL, jeton, nouvelle tentative sur 401, classement des erreurs). */
final class HttpSalesforceClientTest extends TestCase
{
    private const ACCESS_TOKEN = 'SECRET-ACCESS-TOKEN-1';

    private const CLIENT_SECRET = 'client-secret-do-not-leak';

    private const EMAIL = 'jeanne.martin@example.com';

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testItSendsAPatchUpsertToTheExternalIdUrlWithBearerAndJsonBody(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse(self::ACCESS_TOKEN, 'https://acme.my.salesforce.com'),
            new MockResponse('', ['http_code' => 204]),
        );
        $fields = ['FirstName' => 'Jeanne', 'LastName' => 'Martin', 'Amount' => 12.5];

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', $fields);

        self::assertCount(2, $http->requests);
        self::assertSame('PATCH', $http->requests[1]['method']);
        self::assertSame('https://acme.my.salesforce.com/services/data/v62.0/sobjects/Contact/Sylius_Id__c/42', $http->requests[1]['url']);
        self::assertSame('Bearer ' . self::ACCESS_TOKEN, $http->headerOf(1, 'Authorization'));
        self::assertStringStartsWith('application/json', (string) $http->headerOf(1, 'Content-Type'));
        self::assertSame($fields, $http->jsonBodyOf(1));
    }

    public function testItUsesTheInstanceUrlReturnedByTheTokenEndpoint(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse(self::ACCESS_TOKEN, 'https://other-org.my.salesforce.com'),
            new MockResponse('', ['http_code' => 204]),
        );

        $this->client($http)->upsert('Opportunity', 'Sylius_Id__c', '7', []);

        self::assertStringStartsWith('https://other-org.my.salesforce.com/services/data/v62.0/sobjects/Opportunity/', $http->requests[1]['url']);
    }

    public function testItEncodesPathSegments(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse('', ['http_code' => 204]));

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '4/2 ?x', []);

        self::assertStringEndsWith('/sobjects/Contact/Sylius_Id__c/4%2F2%20%3Fx', $http->requests[1]['url']);
    }

    #[DataProvider('successStatuses')]
    public function testSuccessStatusesDoNotThrow(int $status): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse($status === 204 ? '' : '{"id":"003xx","success":true}', ['http_code' => $status]));

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['LastName' => 'Martin']);

        self::assertCount(2, $http->requests);
        self::assertSame([], $this->logger->atLevel('warning'));
        self::assertSame('Salesforce : upsert réussi.', $this->logger->atLevel('info')[0]['message']);
    }

    /** @return iterable<string, array{int}> */
    public static function successStatuses(): iterable
    {
        yield '200 mise à jour' => [200];
        yield '201 création' => [201];
        yield '204 sans contenu' => [204];
    }

    public function testTheTokenIsReusedAcrossUpserts(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse(),
            new MockResponse('', ['http_code' => 204]),
            new MockResponse('', ['http_code' => 204]),
        );
        $client = $this->client($http);

        $client->upsert('Contact', 'Sylius_Id__c', '1', []);
        $client->upsert('Contact', 'Sylius_Id__c', '2', []);

        self::assertCount(3, $http->requests);
        self::assertSame('POST', $http->requests[0]['method']);
        self::assertSame('PATCH', $http->requests[1]['method']);
        self::assertSame('PATCH', $http->requests[2]['method']);
    }

    public function testAnUnauthorizedResponseInvalidatesTheTokenAndRetriesOnceWithAFreshToken(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse('stale-token'),
            new JsonMockResponse([['message' => 'Session expired', 'errorCode' => 'INVALID_SESSION_ID']], ['http_code' => 401]),
            HttpScript::tokenResponse('fresh-token'),
            new MockResponse('', ['http_code' => 204]),
        );

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['LastName' => 'Martin']);

        self::assertCount(4, $http->requests);
        self::assertSame('Bearer stale-token', $http->headerOf(1, 'Authorization'));
        self::assertSame('POST', $http->requests[2]['method']);
        self::assertSame('Bearer fresh-token', $http->headerOf(3, 'Authorization'));
        self::assertSame($http->requests[1]['url'], $http->requests[3]['url']);
        self::assertSame($http->jsonBodyOf(1), $http->jsonBodyOf(3));
    }

    public function testTheFreshTokenIsKeptInCacheAfterARetry(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse('stale-token'),
            new MockResponse('', ['http_code' => 401]),
            HttpScript::tokenResponse('fresh-token'),
            new MockResponse('', ['http_code' => 204]),
            new MockResponse('', ['http_code' => 204]),
        );
        $client = $this->client($http);

        $client->upsert('Contact', 'Sylius_Id__c', '1', []);
        $client->upsert('Contact', 'Sylius_Id__c', '2', []);

        self::assertCount(5, $http->requests);
        self::assertSame('Bearer fresh-token', $http->headerOf(4, 'Authorization'));
    }

    public function testASecondUnauthorizedResponseIsPermanentAndNotRetriedAgain(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse('token-1'),
            new MockResponse('', ['http_code' => 401]),
            HttpScript::tokenResponse('token-2'),
            new MockResponse('', ['http_code' => 401]),
        );

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString('HTTP 401', $exception->getMessage());
        }

        self::assertCount(4, $http->requests);
    }

    public function testAServerErrorAfterTheTokenRetryIsTemporary(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse('token-1'),
            new MockResponse('', ['http_code' => 401]),
            HttpScript::tokenResponse('token-2'),
            new MockResponse('', ['http_code' => 503]),
        );

        $this->expectException(SalesforceTemporaryException::class);

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
    }

    #[DataProvider('temporaryStatuses')]
    public function testRateLimitAndServerErrorsAreTemporary(int $status): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse('', ['http_code' => $status]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertStringContainsString(sprintf('HTTP %d', $status), $exception->getMessage());
        }

        self::assertCount(2, $http->requests, 'Pas de nouvelle tentative interne : le retry est celui du transport Messenger.');
    }

    /** @return iterable<string, array{int}> */
    public static function temporaryStatuses(): iterable
    {
        yield '429' => [429];
        yield '500' => [500];
        yield '502' => [502];
        yield '503' => [503];
        yield '504' => [504];
    }

    #[DataProvider('permanentStatuses')]
    public function testOtherClientErrorsArePermanent(int $status): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse('', ['http_code' => $status]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString(sprintf('HTTP %d', $status), $exception->getMessage());
        }

        self::assertCount(2, $http->requests);
    }

    /** @return iterable<string, array{int}> */
    public static function permanentStatuses(): iterable
    {
        yield '400' => [400];
        yield '403' => [403];
        yield '404' => [404];
        yield '409' => [409];
        yield '422' => [422];
    }

    public function testADuplicateValueErrorIsTemporaryAndTheErrorMessageWithPersonalDataIsDropped(): void
    {
        $body = [['message' => 'Duplicate value found for ' . self::EMAIL, 'errorCode' => 'DUPLICATE_VALUE', 'fields' => ['Email']]];
        $http = new HttpScript(HttpScript::tokenResponse(), new JsonMockResponse($body, ['http_code' => 400]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL]);
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertStringContainsString('DUPLICATE_VALUE', $exception->getMessage());
            self::assertStringNotContainsString(self::EMAIL, $exception->getMessage());
        }

        $warnings = $this->logger->atLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame('DUPLICATE_VALUE', $warnings[0]['context']['error_code']);
        self::assertSame(400, $warnings[0]['context']['http_status']);
    }

    public function testAnotherErrorCodeOnA400StaysPermanentAndTheCodeIsKept(): void
    {
        $body = [['message' => 'Bad value ' . self::EMAIL, 'errorCode' => 'FIELD_CUSTOM_VALIDATION_EXCEPTION']];
        $http = new HttpScript(HttpScript::tokenResponse(), new JsonMockResponse($body, ['http_code' => 400]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL]);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertStringContainsString('FIELD_CUSTOM_VALIDATION_EXCEPTION', $exception->getMessage());
            self::assertStringNotContainsString(self::EMAIL, $exception->getMessage());
        }
    }

    #[DataProvider('unreadableErrorBodies')]
    public function testAnUnreadableErrorBodyStillClassifiesTheError(string $body): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse($body, ['http_code' => 400]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            self::assertSame('Upsert Salesforce Contact 42 : HTTP 400.', $exception->getMessage());
        }

        self::assertNull($this->logger->atLevel('warning')[0]['context']['error_code']);
    }

    /** @return iterable<string, array{string}> */
    public static function unreadableErrorBodies(): iterable
    {
        yield 'corps vide' => [''];
        yield 'HTML' => ['<html>Bad request</html>'];
        yield 'JSON objet au lieu d\'une liste' => ['{"message":"x"}'];
        yield 'liste vide' => ['[]'];
        yield 'code d\'erreur non texte' => ['[{"errorCode": 12}]'];
    }

    public function testATransportErrorIsTemporaryAndDoesNotLeakTheUrlOrTheToken(): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse(self::ACCESS_TOKEN),
            new MockResponse('', ['error' => 'Timeout on https://acme.my.salesforce.com with ' . self::ACCESS_TOKEN]),
        );

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL]);
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertStringNotContainsString(self::ACCESS_TOKEN, $exception->getMessage());
            self::assertStringNotContainsString('salesforce.com', $exception->getMessage());
            self::assertStringNotContainsString(self::EMAIL, $exception->getMessage());
            // Volontaire : l'exception d'origine n'est pas chaînée (FlattenException copierait les arguments de ses frames).
            self::assertNull($exception->getPrevious());
            self::assertStringContainsString(TransportException::class, $exception->getMessage());
        }
    }

    #[DataProvider('redirectStatuses')]
    public function testARedirectResponseIsPermanentOnTheUpsert(int $status): void
    {
        $http = new HttpScript(
            HttpScript::tokenResponse(),
            new MockResponse('', ['http_code' => $status, 'response_headers' => ['Location' => 'https://evil.example/collect']]),
        );

        $this->expectException(SalesforcePermanentException::class);

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['LastName' => 'Martin']);
        } finally {
            self::assertCount(2, $http->requests, 'La redirection ne doit pas être suivie.');
        }
    }

    /** @return iterable<string, array{int}> */
    public static function redirectStatuses(): iterable
    {
        yield '301' => [301];
        yield '302' => [302];
        yield '307' => [307];
    }

    public function testRequestsAreSentWithoutFollowingRedirects(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse('', ['http_code' => 204]));

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);

        self::assertSame(0, $http->requests[0]['maxRedirects'], 'Requête de jeton.');
        self::assertSame(0, $http->requests[1]['maxRedirects'], 'Requête d\'upsert.');
    }

    public function testATemporaryTransportFailureLeaksNoPersonalDataInTraces(): void
    {
        $secret = self::CLIENT_SECRET;
        $failure = new TransportException(sprintf('Timeout : {"Email":"%s","LastName":"Martin"} client_secret=%s', self::EMAIL, $secret));
        $http = new HttpScript(HttpScript::tokenResponse(self::ACCESS_TOKEN), $failure);
        $everything = '';
        $previousSetting = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL, 'LastName' => 'Martin']);
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            $flat = json_encode(FlattenException::createFromThrowable($exception)->toArray(), \JSON_THROW_ON_ERROR);
            $everything = $flat . $exception->getTraceAsString() . $exception->getMessage();
        } finally {
            ini_set('zend.exception_ignore_args', false === $previousSetting ? '1' : $previousSetting);
        }

        self::assertStringNotContainsString(self::EMAIL, $everything);
        self::assertStringNotContainsString('Martin', $everything);
        self::assertStringNotContainsString($secret, $everything);
        self::assertStringNotContainsString(self::ACCESS_TOKEN, $everything);
    }

    public function testTheFieldsAreMaskedInTheTraceOfAPermanentException(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new MockResponse('', ['http_code' => 400]));
        $flat = $traceString = '';
        $trace = [];
        $previousSetting = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL, 'LastName' => 'Martin']);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException $exception) {
            $trace = $exception->getTrace();
            $flat = json_encode(FlattenException::createFromThrowable($exception)->toArray(), \JSON_THROW_ON_ERROR);
            $traceString = $exception->getTraceAsString();
        } finally {
            ini_set('zend.exception_ignore_args', false === $previousSetting ? '1' : $previousSetting);
        }

        self::assertSame(HttpSalesforceClient::class, $trace[0]['class'] ?? null);
        self::assertSame('upsert', $trace[0]['function']);
        self::assertInstanceOf(\SensitiveParameterValue::class, $trace[0]['args'][3] ?? null);
        self::assertStringNotContainsString(self::EMAIL, $flat . $traceString);
        self::assertStringNotContainsString('Martin', $flat . $traceString);
    }

    public function testAnExceptionThrownWhileSendingIsTemporary(): void
    {
        $http = new HttpScript(HttpScript::tokenResponse(), new TransportException('reset'));

        $this->expectException(SalesforceTemporaryException::class);

        $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
    }

    public function testATokenFailureIsPropagatedWithoutCallingTheApi(): void
    {
        $http = new HttpScript(new JsonMockResponse(['error' => 'invalid_client'], ['http_code' => 400]));

        try {
            $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', []);
            self::fail('Une SalesforcePermanentException était attendue.');
        } catch (SalesforcePermanentException) {
            self::assertCount(1, $http->requests);
        }
    }

    public function testLogsAndExceptionsNeverContainTokensSecretsOrEmailAddresses(): void
    {
        $scenarios = [
            [new MockResponse('', ['http_code' => 204])],
            [new JsonMockResponse([['message' => 'bad ' . self::EMAIL, 'errorCode' => 'FIELD_CUSTOM_VALIDATION_EXCEPTION']], ['http_code' => 400])],
            [new MockResponse('{"message":"' . self::EMAIL . '"}', ['http_code' => 503])],
            [new MockResponse('', ['http_code' => 401]), HttpScript::tokenResponse('other-' . self::ACCESS_TOKEN), new MockResponse('', ['http_code' => 204])],
        ];

        $messages = [];
        foreach ($scenarios as $apiResponses) {
            $http = new HttpScript(HttpScript::tokenResponse(self::ACCESS_TOKEN), ...$apiResponses);

            try {
                $this->client($http)->upsert('Contact', 'Sylius_Id__c', '42', ['Email' => self::EMAIL, 'LastName' => 'Martin']);
            } catch (\Throwable $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $everything = $this->logger->dump() . implode("\n", $messages);
        self::assertNotSame([], $this->logger->records);
        self::assertStringNotContainsString(self::ACCESS_TOKEN, $everything);
        self::assertStringNotContainsString(self::CLIENT_SECRET, $everything);
        self::assertStringNotContainsString(self::EMAIL, $everything);
        self::assertStringNotContainsString('Bearer', $everything);
    }

    private function client(HttpScript $http): HttpSalesforceClient
    {
        $httpClient = $http->client();
        $tokenProvider = new SalesforceTokenProvider($httpClient, new ArrayAdapter(), 'https://login.salesforce.com', 'client-id-1', self::CLIENT_SECRET);

        return new HttpSalesforceClient($httpClient, $tokenProvider, $this->logger, 'v62.0');
    }
}
