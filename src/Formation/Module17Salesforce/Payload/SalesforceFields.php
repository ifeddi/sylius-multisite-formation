<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Payload;

/**
 * Formation M17 : noms d'objets et de champs Salesforce, centralisés.
 *
 * ATTENTION : les champs personnalisés (suffixe « __c ») sont à créer dans l'organisation Salesforce
 * (ou à renommer ici pour suivre l'organisation réelle). Rien n'a été vérifié contre une organisation :
 * aucun compte Salesforce de test n'est disponible.
 *  - Sylius_Id__c : texte, « External ID » et « Unique », sur Contact et sur Opportunity (requis pour l'upsert) ;
 *  - Sylius_Origin_Site__c : texte, sur Contact (code du channel d'origine) ;
 *  - Sylius_Site__c : texte, sur Opportunity (code du channel de la commande) ;
 *  - Sylius_Currency__c : texte, sur Opportunity (code ISO de la devise de la commande, ex. « EUR »).
 */
final class SalesforceFields
{
    public const CONTACT = 'Contact';

    public const OPPORTUNITY = 'Opportunity';

    public const CONTACT_EXTERNAL_ID = 'Sylius_Id__c';

    public const OPPORTUNITY_EXTERNAL_ID = 'Sylius_Id__c';

    public const CONTACT_SITE = 'Sylius_Origin_Site__c';

    public const OPPORTUNITY_SITE = 'Sylius_Site__c';

    // Champ personnalisé à créer dans l'organisation Salesforce (CurrencyIsoCode n'existe que dans les organisations multi-devises).
    public const OPPORTUNITY_CURRENCY = 'Sylius_Currency__c';

    public const OPPORTUNITY_STAGE_CLOSED_WON = 'Closed Won';

    private function __construct()
    {
    }
}
