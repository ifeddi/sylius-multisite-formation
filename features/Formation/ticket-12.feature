# language: fr
@ticket-12 @ui
Fonctionnalité: [S1-3] Lier un fournisseur à un produit : relation, colonne et filtre dans l'administration
  Scénarios issus des critères d'acceptation du ticket #12 (S1-3), complétés à la main :
  la grille des produits de l'administration montre le fournisseur de chaque produit, se filtre par fournisseur,
  et la suppression d'un fournisseur laisse ses produits en place (ils n'ont alors plus de fournisseur).
  Les étapes en anglais qui parlent d'administration viennent des contextes de Sylius (à confirmer avec Behat 4, voir
  docs/formation/behat.md) ; celles qui parlent de fournisseur viendront du contexte du projet, à écrire après validation.

  Contexte:
    Étant donné the store operates on a single channel in "French (France)" locale
    Et there is a supplier "Maison Dupont"
    Et there is a supplier "Source Claire"
    Et the store has a product "Huile d'olive vierge extra 750 ml" supplied by "Maison Dupont"
    Et the store has a product "Eau de source 1 L" supplied by "Source Claire"
    Et the store has a product "Sel de Guérande"
    Et I am logged in as an administrator

  Scénario: La colonne « Fournisseur » est visible dans /admin/products/.
    Quand I want to browse products
    Alors I should see the "Fournisseur" column in the products grid
    Et the product "Huile d'olive vierge extra 750 ml" should show the supplier "Maison Dupont" in the grid
    Et the product "Sel de Guérande" should show no supplier in the grid

  Scénario: Le filtre fournisseur ne garde que les produits de ce fournisseur.
    Quand I want to browse products
    Et I filter the products by the supplier "Maison Dupont"
    Alors I should see a single product in the list
    Et I should see the product "Huile d'olive vierge extra 750 ml" in the list

  Scénario: Supprimer un fournisseur ne supprime pas ses produits.
    Quand I delete the supplier "Maison Dupont"
    Et I want to browse products
    Alors I should see the product "Huile d'olive vierge extra 750 ml" in the list
    Et the product "Huile d'olive vierge extra 750 ml" should show no supplier in the grid
