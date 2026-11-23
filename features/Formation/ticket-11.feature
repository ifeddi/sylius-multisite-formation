# language: fr
@ticket-11 @ui
Fonctionnalité: Afficher l'origine du produit sur la fiche produit de la boutique
  Scénarios issus des critères d'acceptation du ticket #11 (S1-2), complétés à la main :
  le Twig Hook de la fiche produit affiche « Origine : pays », ne montre rien sans origine et échappe le HTML.
  Les étapes en anglais viennent des contextes de Sylius (qui désignent une langue par son nom, ici fr_FR = « French (France) ») ;
  celles qui parlent de l'origine viennent du contexte du projet.

  Contexte:
    Étant donné the store operates on a single channel in "French (France)" locale
    Et the store has a product "Huile d'olive vierge extra 750 ml"

  Scénario: Le produit OLIVE_OIL affiche « Origine : Italie » sur le site français
    Étant donné this product has the origin "Italie"
    Quand I view product "Huile d'olive vierge extra 750 ml" in the "French (France)" locale
    Alors I should see the origin line "Origine : Italie"

  Scénario: Un produit sans origine n'affiche rien
    Quand I view product "Huile d'olive vierge extra 750 ml" in the "French (France)" locale
    Alors I should see the product name "Huile d'olive vierge extra 750 ml"
    Et I should not see any origin line

  Scénario: Une origine contenant du HTML est échappée
    Étant donné this product has the origin "<b>gras</b>"
    Quand I view product "Huile d'olive vierge extra 750 ml" in the "French (France)" locale
    Alors I should see the origin line "Origine : <b>gras</b>"
    Et the origin line "Origine : <b>gras</b>" is shown as plain text
