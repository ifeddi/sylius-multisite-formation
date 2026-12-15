# language: fr
@ticket-15 @api
Fonctionnalité: [S1-6] Livraison offerte au-dessus d'un seuil, par channel
  Scénarios issus des critères d'acceptation du ticket #15 (S1-6), complétés à la main :
  la livraison est offerte au-dessus d'un seuil propre à chaque channel, dans sa devise.
  Seuils validés : HQ 75 EUR, France 60 EUR, Allemagne 80 EUR. Le seuil allemand est au-dessus du seuil
  français, condition du troisième critère. Les États-Unis gardent free_shipping_us (75 USD).
  Les étapes en anglais qui parlent du « multisite dataset » viennent du contexte du projet : elles reproduisent le site
  (code, devise, langue, zone) et sa promotion de livraison offerte tels que définis dans
  config/packages/formation_m14_multisite_fixtures.yaml, pour tester la configuration livrée et non une promotion
  recréée à la main. Les autres étapes viennent des contextes de Sylius.
  Amendement validé le 14 décembre 2026 : le channel par défaut de Sylius est en USD et sans zone de livraison,
  d'où l'étape qui reproduit le site du jeu de données. Second amendement validé le même jour : l'étape Sylius
  « my cart shipping should be for free » attend « $0.00 » en dur (CartContext.php:164), remplacée par le total « €0.00 ».

  Scénario: Panier français sous le seuil : livraison facturée.
    Étant donné the store operates on the "SITE_FR" site of the multisite dataset
    Et the store has "Colissimo" shipping method with "€10.00" fee
    Et the store has a product "Panier garni" priced at "€50.00"
    Et the free shipping promotion of the multisite dataset applies to this channel
    Et I am a logged in customer
    Quand I add product "Panier garni" to the cart
    Alors my cart items total should be "€50.00"
    Et my cart shipping total should be "€10.00"

  Scénario: Panier français au-dessus du seuil : livraison à 0.
    Étant donné the store operates on the "SITE_FR" site of the multisite dataset
    Et the store has "Colissimo" shipping method with "€10.00" fee
    Et the store has a product "Coffret de vins" priced at "€70.00"
    Et the free shipping promotion of the multisite dataset applies to this channel
    Et I am a logged in customer
    Quand I add product "Coffret de vins" to the cart
    Alors my cart items total should be "€70.00"
    Et my cart shipping total should be "€0.00"

  Scénario: Panier allemand au-dessus du seuil français mais sous celui de l'Allemagne : livraison facturée.
    Étant donné the store operates on the "SITE_DE" site of the multisite dataset
    Et the store has "Colissimo" shipping method with "€10.00" fee
    Et the store has a product "Coffret de vins" priced at "€70.00"
    Et the free shipping promotion of the multisite dataset applies to this channel
    Et I am a logged in customer
    Quand I add product "Coffret de vins" to the cart
    Alors my cart items total should be "€70.00"
    Et my cart shipping total should be "€10.00"
