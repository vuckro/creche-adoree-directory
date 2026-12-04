# Crèche Adorée — Annuaire (`creche-adoree-directory`)

Extension WordPress sur mesure gérant l'annuaire SEO des crèches partenaires de **Crèche Adorée** (`crecheadoree.fr`), sans dépendance payante ni constructeur de pages.

## Prérequis
- PHP 8.1+ (avec extension `zip` et `simplexml` pour la lecture native `.xlsx`)
- WordPress 6.5+

## Architecture
- `creche-adoree-directory.php` : point d'entrée, autoloader PSR-4 léger, hooks d'activation/désactivation.
- `includes/data/` : normalisation des slugs, codes postaux, 101 départements INSEE, arrondissements PLM (Paris `75001`–`75020` + `75116` -> `75016`, Lyon, Marseille).
- `includes/db/` : schéma SQL indexé (`cad_villes`, `cad_creches`, `cad_redirects`, `cad_moderation`) et repositories.
- `includes/import/` : lecteur natif CSV/XLSX, validation métier, import Création, import Modification (avec prévisualisation et règle anti-effacement), import textes villes, export CSV UTF-8 BOM.
- `includes/routing/` : règles de réécriture `/creche/...` et gestionnaire des redirections `301`/`410`.
- `includes/admin/` : interface d'administration WordPress (crèches, villes, import/export, réglages).
- `includes/cli/` : commandes WP-CLI `wp cad`.

## Commandes WP-CLI
```bash
wp cad status
wp cad import-creches /chemin/Creche.xlsx --mode=create
wp cad import-creches /chemin/Creche.xlsx --mode=update
wp cad import-villes /chemin/Ville.xlsx
wp cad flush
```
