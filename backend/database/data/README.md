# Catalogue officiel FOREVER Côte d'Ivoire

`forever_ci_catalogue_2023.json` (et sa copie `.csv`) contient les 84 références du
**catalogue produits 2023 de la zone CIV**, publié par Forever Living Products :

- Lien officiel : https://cdn.foreverliving.com/global-assets/shop-link/CIV/Forever_Living_Products_Zone_CIV-Catalogue_2023.pdf
- Trouvé depuis : https://foreverliving.com/civ/fr-ci/home (lien « Shop » du pays Côte d'Ivoire)
- Extraction : 19/12/2026, lecture page par page du PDF (document scanné, sans texte sélectionnable) et transcription manuelle.

## Champs

| Champ | Contenu |
|---|---|
| `reference` | Code produit imprimé à côté du prix (ex. `015`). F15 regroupe 6 codes. |
| `name`, `category` | Nom et rubrique du catalogue (Boissons, Ruche, Nutrition, Gestion de poids, Soins de la peau, Soins personnels, Combo Packs). |
| `format` | Contenance imprimée (ex. `1 L`, `60 comprimés`). |
| `price_fcfa` | Prix en FCFA imprimé dans le catalogue 2023. |
| `case_credits` | Valeur « cc » imprimée (non chargée en base, aucune colonne prévue). |
| `description` | Texte officiel du catalogue, repris tel quel. |
| `usage_instructions` | **Inconnu** : le catalogue CI ne donne pas de mode d'emploi. |
| `image_url` | **Inconnu** : aucune URL d'image produit officielle n'est publiée pour la CI. |
| `notes` | Points à vérifier (voir ci-dessous). |

## Points à vérifier avec Forever Côte d'Ivoire

- Les prix datent du catalogue **2023** : ils peuvent avoir changé.
- **Forever Fast Break (520)** : 4 500 FCFA affiché avec « Boîte de 12 barres » et « 1 barre / 0,021 cc » ; le prix semble être par barre.
- **Forever Nature-Min (037)** : le catalogue imprime « 18 comprimés », le flacon illustré indique 180.
- **Forever iVision (624)** : format non imprimé (60 gélules d'après l'étiquette), cc absent.
- **Vitolize Homme (374)** : cc imprimé 0,012 (probablement 0,120).
- **F15** : 6 codes (528, 529, 532, 533, 536, 537) sans correspondance indiquée avec les variantes.
- **Forever CardioHealth (312)** : « disponible jusqu'à épuisement du stock ».

## Chargement

```bash
php artisan codyng:import-catalogue            # charge / met à jour par référence
php artisan codyng:import-catalogue --dry-run  # simulation
```

`php artisan db:seed` l'exécute aussi (ForeverCatalogueSeeder, y compris en production).
L'import supprime (suppression logique) les produits de démonstration `DEMO-…`,
ne remplit pas `selling_points` (à valider par un administrateur) et ne touche pas
aux arguments déjà saisis.

Les descriptions officielles contiennent des allégations santé ; le catalogue porte
la mention FDA « Ce produit n'est pas destiné à diagnostiquer, traiter, guérir ou
prévenir une maladie ». L'agent IA ne doit citer que les `selling_points` validés.
