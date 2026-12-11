# AUTOVISION : base de données

Version simplifiée : **6 tables** pour les comptes, voitures, photos, marques, modèles et commandes.

## 1. Conventions

- MySQL 8.0, jeu de caractères `utf8mb4`, interclassement `utf8mb4_unicode_ci`.
- Noms de tables et de colonnes en `snake_case` ; propriétés PHP en `camelCase` (Doctrine fait la correspondance).
- Dates en UTC ; l'affichage en heure de Tunis se fait dans Twig.
- Les valeurs de choix sont des `VARCHAR` (pas le type `ENUM` MySQL) : en ajouter une ne demande pas de migration.
- Le prix est un entier en dinars tunisiens (TND), sans millimes.
- Les changements de schéma sont enregistrés dans `migrations/`.

## 2. Tables

### `app_user` : comptes (entité `User`)

| Colonne | Type | Contrainte |
|---|---|---|
| id | INT, auto-incrément | clé primaire |
| email | VARCHAR(180) | **unique**, en minuscules |
| roles | JSON | `[]` ou `["ROLE_ADMIN"]` (`ROLE_USER` est ajouté par le code) |
| password | VARCHAR(255) | mot de passe haché |
| first_name, last_name | VARCHAR(80) | obligatoires |
| phone | VARCHAR(20) | facultatif |
| is_active | BOOLEAN | un compte désactivé ne peut pas se connecter |
| created_at | DATETIME | |

### `brand` et `car_model` : référentiel des voitures

| Table | Colonnes |
|---|---|
| `brand` | id, name (unique), slug (unique), logo_filename (facultatif), is_active |
| `car_model` | id, brand_id (clé étrangère), name, slug, is_active ; **unique** (brand_id, slug) |

On **désactive** une marque ou un modèle au lieu de le supprimer : les clés étrangères sont en `RESTRICT`.

### `car_listing` : annonces (entité `CarListing`)

| Colonne | Type | Remarque |
|---|---|---|
| id | INT | clé primaire |
| owner_id | clé étrangère vers `app_user` | `ON DELETE CASCADE` |
| car_model_id | clé étrangère vers `car_model` | `ON DELETE RESTRICT` |
| title | VARCHAR(160) | 5 à 160 caractères |
| slug | VARCHAR(190) | calculé depuis le titre ; décoratif dans l'adresse |
| description | LONGTEXT | 5 000 caractères au plus |
| price | INT | > 0 (TND) |
| year | SMALLINT | de 1950 à l'année prochaine (liste du formulaire) |
| mileage | INT | ≥ 0 |
| fuel_type, transmission, body_type | VARCHAR(20) | valeurs définies dans `ReferenceCatalogue` |
| vehicle_condition | VARCHAR(10) | `new` ou `used` (colonne ainsi nommée car `condition` gêne en SQL) |
| color | VARCHAR(40) | facultatif, choisi parmi 14 couleurs |
| doors, seats, horse_power, fiscal_horse_power, engine_displacement | nombres | facultatifs |
| region, city | VARCHAR(80) | gouvernorat (liste de 24), ville |
| contact_phone | VARCHAR(20) | numéro fourni au client après acceptation |
| status | VARCHAR(20) | `published` ou `sold` pour les voitures gérées par l'admin |
| refusal_comment | LONGTEXT | ancien champ conservé pour les données existantes, non utilisé |
| view_count | INT non signé | |
| created_at, published_at | DATETIME | `published_at` : première publication |

### `listing_image` : photos d'une annonce

id, listing_id (`ON DELETE CASCADE`), filename (**unique**, nom choisi par le serveur), position, is_main. La première photo ajoutée est la photo principale ; si on la retire, la suivante prend sa place.

### `car_order` : commandes

| Colonne | Type | Remarque |
|---|---|---|
| id | INT | clé primaire |
| buyer_id | clé étrangère vers `app_user` | membre qui commande |
| listing_id | clé étrangère vers `car_listing` | voiture commandée |
| status | VARCHAR(20) | `pending`, `accepted` ou `cancelled` |
| created_at | DATETIME | date de la commande |

## 3. Valeurs proposées dans les formulaires

Les statuts et caractéristiques sont des chaînes simples (`published`, `pending`, `petrol`, `manual`, etc.). Les choix et leurs libellés français sont regroupés dans `src/Catalog/ReferenceCatalogue.php`.

## 4. Suppressions

| Quand on supprime... | ...il arrive |
|---|---|
| un compte ou une voiture lié à une commande | suppression refusée (`RESTRICT`) pour conserver l'historique |
| une annonce | ses lignes de photos partent (`CASCADE`) |
| une marque ou un modèle utilisé | **refusé** (`RESTRICT`) : on le désactive |

## 5. Mise en place locale

```powershell
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n      # efface la base de développement
php bin/console doctrine:schema:validate
```

Pour repartir de zéro : `doctrine:schema:drop --force --full-database`, supprimer le fichier de `migrations/`, `make:migration`, puis `migrate`.
