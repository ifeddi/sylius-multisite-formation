<?php

declare(strict_types=1);

use App\Tests\Formation\Behat\Context\MultisiteDatasetContext;
use App\Tests\Formation\Behat\Context\ProductOriginContext;
use App\Tests\Formation\Behat\Context\SupplierContext;
use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Filter\TagFilter;
use Behat\Config\Formatter\PrettyFormatter;
use Behat\Config\GherkinOptions;
use Behat\Config\Profile;
use Behat\Config\Suite;
use Behat\Config\TesterOptions;
use Behat\MinkExtension\ServiceContainer\MinkExtension;
use DMore\ChromeExtension\Behat\ServiceContainer\ChromeExtension;
use FriendsOfBehat\ExcludeSpecificationsExtension\ServiceContainer\ExcludeSpecificationsExtension;
use FriendsOfBehat\MinkDebugExtension\ServiceContainer\MinkDebugExtension;
use FriendsOfBehat\SuiteSettingsExtension\ServiceContainer\SuiteSettingsExtension;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;
use FriendsOfBehat\VariadicExtension\ServiceContainer\VariadicExtension;
use Robertfausk\Behat\PantherExtension\ServiceContainer\PantherExtension;
use SyliusLabs\SuiteTagsExtension\ServiceContainer\SuiteTagsExtension;

return (new Config())
    ->import('vendor/sylius/sylius/src/Sylius/Behat/Resources/config/suites.php')
    ->withProfile(
        (new Profile('default'))
        // Suite du projet (ticket #28) : les scénarios de features/Formation, sur la session Mink « symfony » (sans navigateur).
        // Les squelettes générés par formation:behat:generate sont étiquetés @todo : le filtre ci-dessous les ignore tant que leurs étapes ne sont pas écrites.
        ->withSuite(
            (new Suite('formation'))
            ->withPaths('features/Formation')
            // Les scénarios @api tournent dans la suite formation_api (voir plus bas)
            ->withFilter(new TagFilter('~@api'))
            ->withContexts(
                'sylius.behat.context.hook.bad_gateway',
                'sylius.behat.context.hook.doctrine_orm',
                'sylius.behat.context.hook.session',
            )
            ->withContexts(
                'sylius.behat.context.setup.admin_security',
                'sylius.behat.context.setup.channel',
                'sylius.behat.context.setup.currency',
                'sylius.behat.context.setup.locale',
                'sylius.behat.context.setup.product',
                'sylius.behat.context.setup.shipping_category',
                'sylius.behat.context.setup.taxation',
            )
            ->withContexts(
                'sylius.behat.context.transform.channel',
                'sylius.behat.context.transform.currency',
                'sylius.behat.context.transform.lexical',
                'sylius.behat.context.transform.locale',
                'sylius.behat.context.transform.product',
                'sylius.behat.context.transform.shared_storage',
            )
            ->withContexts(
                'sylius.behat.context.ui.shop.product',
                ProductOriginContext::class,
                SupplierContext::class,
            ),
        )
        // Suite du projet pour les scénarios testés par l'API de la boutique (ticket #15) : l'ajout au panier de la boutique
        // est un composant Live (JavaScript) que la session « symfony » ne sait pas exécuter, et les contextes panier API de
        // Sylius définissent les mêmes étapes que ses contextes UI : ils ne peuvent pas cohabiter dans la suite « formation ».
        ->withSuite(
            (new Suite('formation_api'))
            ->withPaths('features/Formation')
            ->withFilter(new TagFilter('@api'))
            ->withContexts(
                'sylius.behat.context.hook.doctrine_orm',
                'sylius.behat.context.hook.guest_cart',
            )
            ->withContexts(
                'sylius.behat.context.setup.channel',
                'sylius.behat.context.setup.currency',
                'sylius.behat.context.setup.locale',
                'sylius.behat.context.setup.product',
                'sylius.behat.context.setup.shipping',
                'sylius.behat.context.setup.shipping_category',
                'sylius.behat.context.setup.shop_api_security',
            )
            ->withContexts(
                'sylius.behat.context.transform.cart',
                'sylius.behat.context.transform.channel',
                'sylius.behat.context.transform.lexical',
                'sylius.behat.context.transform.product',
                'sylius.behat.context.transform.shared_storage',
            )
            ->withContexts(
                'sylius.behat.context.api.shop.cart',
                MultisiteDatasetContext::class,
            ),
        )
        ->withFormatter(new PrettyFormatter(paths: false, verbose: true, snippets: false))
        // CLI is excluded as it registers an error handler that mutes fatal errors
        ->withGherkinOptions((new GherkinOptions())->withFilter(new TagFilter('~@todo&&~@cli')))
        ->withTesterOptions((new TesterOptions())
            ->withErrorReporting(\E_ALL & ~(\E_DEPRECATED | \E_USER_DEPRECATED)))
        ->withExtension(new Extension(ChromeExtension::class))
        ->withExtension(new Extension(PantherExtension::class))
        ->withExtension(new Extension(MinkDebugExtension::class, [
            'directory' => 'etc/build',
            'clean_start' => false,
            'screenshot' => true,
        ]))
        ->withExtension(new Extension(MinkExtension::class, [
            'files_path' => '%paths.base%/vendor/sylius/sylius/src/Sylius/Behat/Resources/fixtures/',
            'base_url' => 'http://127.0.0.1:8080/',
            'default_session' => 'symfony',
            'javascript_session' => 'panther',
            'sessions' => [
                'symfony' => [
                    'symfony' => null,
                ],
                'chromedriver' => [
                    'chrome' => [
                        'api_url' => 'http://127.0.0.1:9222',
                        'validate_certificate' => false,
                    ],
                ],
                'chrome_headless_second_session' => [
                    'chrome' => [
                        'api_url' => 'http://127.0.0.1:9222',
                        'validate_certificate' => false,
                    ],
                ],
                'panther' => [
                    'panther' => [
                        'manager_options' => [
                            'connection_timeout_in_ms' => 5000,
                            'request_timeout_in_ms' => 120000,
                            'chromedriver_arguments' => [
                                '--log-path=etc/build/chromedriver.log',
                                '--verbose',
                            ],
                            'capabilities' => [
                                'acceptSslCerts' => true,
                                'acceptInsecureCerts' => true,
                                'unexpectedAlertBehaviour' => 'accept',
                            ],
                        ],
                        'options' => [
                            'browser_arguments' => [
                                '--window-size=1200,1000',
                                '--headless',
                                '--no-sandbox',
                                '--disable-dev-shm-usage',
                                '--disable-gpu',
                                '--disable-infobars',
                                '--disable-features=TranslateUI',
                                '--disable-translate',
                                '--disable-popup-blocking',
                                '--disable-blink-features=AutomationControlled',
                                '--disable-component-extensions-with-background-pages',
                                '--disable-background-networking',
                                '--disable-dev-tools',
                                '--disable-extensions',
                                '--disable-password-manager-leak-detection',
                            ],
                        ],
                    ],
                ],
            ],
            'show_auto' => false,
        ]))
        ->withExtension(new Extension(SymfonyExtension::class, [
            'bootstrap' => 'tests/bootstrap.php',
        ]))
        ->withExtension(new Extension(VariadicExtension::class))
        ->withExtension(new Extension(SuiteSettingsExtension::class, [
            'paths' => [
                'vendor/sylius/sylius/features',
                'features',
            ],
        ]))
        ->withExtension(new Extension(SuiteTagsExtension::class))
        ->withExtension(new Extension(ExcludeSpecificationsExtension::class, [
            'features' => [
                'vendor/sylius/sylius/features/admin/order/managing_orders/handling_order_payment/refunding_order_payment.feature',
            ],
        ])),
    )
;
