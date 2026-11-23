<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Payload\OpportunityPayloadFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\Clock\MockClock;

/** Formation M17 : champs de l'Opportunity Salesforce (montant en unités, date, étape, site, devise). */
final class OpportunityPayloadFactoryTest extends TestCase
{
    public function testItBuildsTheOpportunityFields(): void
    {
        $order = $this->order('000000042', 42, 12345, 'SITE_DE', new \DateTimeImmutable('2026-03-15 23:59:00'));

        self::assertSame(
            [
                'Name' => 'Commande 000000042',
                'Amount' => 123.45,
                'CloseDate' => '2026-03-15',
                'StageName' => 'Closed Won',
                'Sylius_Site__c' => 'SITE_DE',
                'Sylius_Currency__c' => 'EUR',
            ],
            $this->factory()->create($order),
        );
    }

    public function testItSendsTheOrderCurrencyCodeInTheCustomField(): void
    {
        $fields = $this->factory()->create($this->order('000000042', 42, 1000, 'SITE_US', new \DateTimeImmutable('2026-03-15'), true, 'USD'));

        self::assertSame('USD', $fields['Sylius_Currency__c']);
        self::assertArrayNotHasKey('CurrencyIsoCode', $fields, 'CurrencyIsoCode n\'existe que dans les organisations multi-devises.');
    }

    #[DataProvider('absentCurrencies')]
    public function testItOmitsTheCurrencyWhenTheCodeIsNullOrEmpty(?string $currencyCode): void
    {
        $fields = $this->factory()->create($this->order('000000042', 42, 1000, 'SITE_US', new \DateTimeImmutable('2026-03-15'), true, $currencyCode));

        self::assertArrayNotHasKey('Sylius_Currency__c', $fields);
    }

    /** @return iterable<string, array{string|null}> */
    public static function absentCurrencies(): iterable
    {
        yield 'null' => [null];
        yield 'vide' => [''];
    }

    #[DataProvider('totals')]
    public function testItConvertsCentsToUnits(int $cents, float $expected): void
    {
        $fields = $this->factory()->create($this->order('1', 1, $cents, 'SITE_FR', new \DateTimeImmutable('2026-01-01')));

        // assertSame : Amount doit être un float strict, même quand la division est exacte.
        self::assertSame($expected, $fields['Amount']);
    }

    /** @return iterable<string, array{int, float}> */
    public static function totals(): iterable
    {
        yield 'zéro' => [0, 0.0];
        yield 'un centime' => [1, 0.01];
        yield 'montant rond' => [10000, 100.0];
        yield 'montant avec centimes' => [999, 9.99];
        yield 'montant à centimes proche de l\'arrondi' => [1999, 19.99];
    }

    public function testItFallsBackToTheClockWhenCheckoutDateIsMissing(): void
    {
        $factory = new OpportunityPayloadFactory(new MockClock('2026-07-04 10:00:00'));

        $fields = $factory->create($this->order('000000001', 1, 500, 'SITE_FR', null));

        self::assertSame('2026-07-04', $fields['CloseDate']);
    }

    public function testItFallsBackToTheOrderIdWhenTheNumberIsMissing(): void
    {
        $fields = $this->factory()->create($this->order(null, 77, 500, 'SITE_FR', null));

        self::assertSame('Commande 77', $fields['Name']);
    }

    #[DataProvider('absentChannels')]
    public function testItOmitsTheSiteWhenTheChannelIsAbsentOrHasNoCode(?string $channelCode, bool $hasChannel): void
    {
        $order = $this->order('1', 1, 500, $channelCode, null, $hasChannel);

        self::assertArrayNotHasKey('Sylius_Site__c', $this->factory()->create($order));
    }

    /** @return iterable<string, array{string|null, bool}> */
    public static function absentChannels(): iterable
    {
        yield 'pas de channel' => [null, false];
        yield 'code null' => [null, true];
        yield 'code vide' => ['', true];
    }

    private function factory(): OpportunityPayloadFactory
    {
        return new OpportunityPayloadFactory(new MockClock('2026-01-01 00:00:00'));
    }

    private function order(?string $number, ?int $id, int $total, ?string $channelCode, ?\DateTimeInterface $completedAt, bool $hasChannel = true, ?string $currencyCode = 'EUR'): OrderInterface
    {
        $channel = null;
        if ($hasChannel) {
            $channel = $this->createStub(ChannelInterface::class);
            $channel->method('getCode')->willReturn($channelCode);
        }

        $order = $this->createStub(OrderInterface::class);
        $order->method('getCurrencyCode')->willReturn($currencyCode);
        $order->method('getNumber')->willReturn($number);
        $order->method('getId')->willReturn($id);
        $order->method('getTotal')->willReturn($total);
        $order->method('getChannel')->willReturn($channel);
        $order->method('getCheckoutCompletedAt')->willReturn($completedAt);

        return $order;
    }
}
