<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Context;

use App\Tests\Formation\Behat\MultisiteDatasetReader;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Sylius\Behat\Service\SharedStorageInterface;
use Sylius\Bundle\CoreBundle\Fixture\Factory\ExampleFactoryInterface;
use Sylius\Component\Addressing\Factory\ZoneFactoryInterface;
use Sylius\Component\Addressing\Model\CountryInterface;
use Sylius\Component\Addressing\Model\ZoneInterface;
use Sylius\Component\Channel\Factory\ChannelFactoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\PromotionInterface;
use Sylius\Component\Core\Model\ShopBillingDataInterface;
use Sylius\Component\Currency\Model\CurrencyInterface;
use Sylius\Component\Locale\Model\LocaleInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Webmozart\Assert\Assert;

/**
 * Étapes Behat du ticket #15 (S1-6) : reproduisent un site du jeu de données multi-sites et sa promotion « livraison
 * offerte » tels que définis dans config/packages/formation_m14_multisite_fixtures.yaml (lu par MultisiteDatasetReader).
 *
 * Construit sur le modèle de Sylius\Component\Core\Test\Services\DefaultUnitedStatesChannelFactory et de
 * Sylius\Behat\Context\Setup\ChannelContext::storeOperatesOnASingleChannelInUnitedStates().
 *
 * Résolution du channel en environnement test : pas de FakeChannelContext (APP_DEBUG=0, sylius_channel.debug n'est
 * activé qu'en test_cached), donc pas de cookie _channel_code. Le hostname du jeu de données n'est pas recopié : la
 * session Mink visite 127.0.0.1, le résolveur par hostname ne trouve rien et SingleChannelContext retourne l'unique
 * channel du scénario (la base est vidée avant chaque scénario).
 */
final class MultisiteDatasetContext implements Context
{
    /**
     * Les pages de Sylius (FriendsOfBehat SymfonyPage) ouvrent la boutique en en_US et les étapes de panier comparent
     * des montants formatés en en_US (« €70.00 ») : la langue est ajoutée aux langues du channel si elle y manque.
     * La langue par défaut reste celle du jeu de données.
     */
    private const SHOP_UI_LOCALE = 'en_US';

    /** Stratégie de DefaultUnitedStatesChannelFactory et DefaultChannelFactory. */
    private const TAX_CALCULATION_STRATEGY = 'order_items_based';

    private readonly MultisiteDatasetReader $datasetReader;

    /**
     * @param RepositoryInterface<ChannelInterface> $channelRepository
     * @param RepositoryInterface<CountryInterface> $countryRepository
     * @param RepositoryInterface<CurrencyInterface> $currencyRepository
     * @param RepositoryInterface<LocaleInterface> $localeRepository
     * @param RepositoryInterface<ZoneInterface> $zoneRepository
     * @param RepositoryInterface<PromotionInterface> $promotionRepository
     * @param ChannelFactoryInterface<ChannelInterface> $channelFactory
     * @param FactoryInterface<CountryInterface> $countryFactory
     * @param FactoryInterface<CurrencyInterface> $currencyFactory
     * @param FactoryInterface<LocaleInterface> $localeFactory
     * @param ZoneFactoryInterface<ZoneInterface> $zoneFactory
     * @param FactoryInterface<ShopBillingDataInterface> $shopBillingDataFactory
     * @param ExampleFactoryInterface<PromotionInterface> $promotionExampleFactory
     */
    public function __construct(
        private readonly SharedStorageInterface $sharedStorage,
        private readonly RepositoryInterface $channelRepository,
        private readonly RepositoryInterface $countryRepository,
        private readonly RepositoryInterface $currencyRepository,
        private readonly RepositoryInterface $localeRepository,
        private readonly RepositoryInterface $zoneRepository,
        private readonly RepositoryInterface $promotionRepository,
        private readonly ChannelFactoryInterface $channelFactory,
        private readonly FactoryInterface $countryFactory,
        private readonly FactoryInterface $currencyFactory,
        private readonly FactoryInterface $localeFactory,
        private readonly ZoneFactoryInterface $zoneFactory,
        private readonly FactoryInterface $shopBillingDataFactory,
        private readonly ExampleFactoryInterface $promotionExampleFactory,
        string $projectDir,
    ) {
        $this->datasetReader = MultisiteDatasetReader::forProjectDir($projectDir);
    }

    #[Given('the store operates on the :code site of the multisite dataset')]
    public function theStoreOperatesOnTheSiteOfTheMultisiteDataset(string $code): void
    {
        Assert::null($this->channelRepository->findOneBy(['code' => $code]), sprintf('Le channel %s existe déjà dans ce scénario.', $code));

        $definition = $this->datasetReader->channel($code);
        $zoneDefinition = $this->datasetReader->zone($definition['default_tax_zone']);

        $locales = [];
        foreach (array_unique([$definition['default_locale'], ...$definition['locales'], self::SHOP_UI_LOCALE]) as $localeCode) {
            $locales[$localeCode] = $this->provideLocale($localeCode);
        }

        $currencies = [];
        foreach (array_unique([$definition['base_currency'], ...$definition['currencies']]) as $currencyCode) {
            $currencies[$currencyCode] = $this->provideCurrency($currencyCode);
        }

        $countries = [];
        foreach ($zoneDefinition['countries'] as $countryCode) {
            $countries[$countryCode] = $this->provideCountry($countryCode);
        }

        $zone = $this->provideZone($zoneDefinition['code'], $zoneDefinition['name'], $zoneDefinition['countries']);

        /** @var ChannelInterface $channel */
        $channel = $this->channelFactory->createNamed($definition['name']);
        $channel->setCode($definition['code']);
        foreach ($currencies as $currency) {
            $channel->addCurrency($currency);
        }
        $channel->setBaseCurrency($currencies[$definition['base_currency']]);
        foreach ($locales as $locale) {
            $channel->addLocale($locale);
        }
        $channel->setDefaultLocale($locales[$definition['default_locale']]);
        $channel->setDefaultTaxZone($zone);
        $channel->setTaxCalculationStrategy(self::TAX_CALCULATION_STRATEGY);
        $channel->setEnabled($definition['enabled']);
        // ChannelFactory::createNamed() ne crée pas de données de facturation
        $channel->setShopBillingData($this->shopBillingDataFactory->createNew());

        $this->channelRepository->add($channel);

        $clipboard = [
            'channel' => $channel,
            'currency' => $currencies[$definition['base_currency']],
            'locale' => $locales[$definition['default_locale']],
            'zone' => $zone,
        ];
        // Pays de facturation du site s'il appartient à la zone (FR pour SITE_FR, DE pour SITE_DE)
        if (null !== $definition['country_code'] && isset($countries[$definition['country_code']])) {
            $clipboard['country'] = $countries[$definition['country_code']];
        }

        $this->sharedStorage->setClipboard($clipboard);
        $this->sharedStorage->set('channel', $channel);
    }

    #[Given('the free shipping promotion of the multisite dataset applies to this channel')]
    public function theFreeShippingPromotionOfTheMultisiteDatasetAppliesToThisChannel(): void
    {
        $channel = $this->sharedStorage->get('channel');
        Assert::isInstanceOf($channel, ChannelInterface::class);
        $channelCode = $channel->getCode();
        Assert::notNull($channelCode, 'Le channel du scénario n\'a pas de code.');

        // Options brutes du YAML : la fabrique de Sylius applique la même normalisation que le chargement des fixtures
        $promotion = $this->promotionExampleFactory->create($this->datasetReader->freeShippingPromotionFor($channelCode));
        $this->promotionRepository->add($promotion);

        $this->sharedStorage->set('promotion', $promotion);
    }

    private function provideLocale(string $code): LocaleInterface
    {
        $locale = $this->localeRepository->findOneBy(['code' => $code]);
        if (null === $locale) {
            $locale = $this->localeFactory->createNew();
            $locale->setCode($code);
            $this->localeRepository->add($locale);
        }

        return $locale;
    }

    private function provideCurrency(string $code): CurrencyInterface
    {
        $currency = $this->currencyRepository->findOneBy(['code' => $code]);
        if (null === $currency) {
            $currency = $this->currencyFactory->createNew();
            $currency->setCode($code);
            $this->currencyRepository->add($currency);
        }

        return $currency;
    }

    private function provideCountry(string $code): CountryInterface
    {
        $country = $this->countryRepository->findOneBy(['code' => $code]);
        if (null === $country) {
            $country = $this->countryFactory->createNew();
            $country->setCode($code);
            $this->countryRepository->add($country);
        }

        return $country;
    }

    /**
     * @param list<string> $countryCodes
     */
    private function provideZone(string $code, string $name, array $countryCodes): ZoneInterface
    {
        $zone = $this->zoneRepository->findOneBy(['code' => $code]);
        if (null !== $zone) {
            return $zone;
        }

        $zone = $this->zoneFactory->createWithMembers($countryCodes);
        $zone->setCode($code);
        $zone->setName($name);
        $zone->setType(ZoneInterface::TYPE_COUNTRY);
        $this->zoneRepository->add($zone);

        return $zone;
    }
}
