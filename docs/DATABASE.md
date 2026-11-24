# AUTOVISION — Base de données

SGBD : **MySQL 8.0** (moteur InnoDB). Mapping : attributs PHP sur les entités de `src/Entity/`. Le schéma ci-dessous est celui que Doctrine génère (`doctrine:schema:create --dump-sql`) ; la source de vérité après la première migration est le dossier `migrations/`.

## 1. Conventions

| Sujet | Règle |
|---|---|
| Jeu de caractères | `utf8mb4`, collation `utf8mb4_unicode_ci` (insensible à la casse et aux accents : accents, guillemets et emojis acceptés) |
| Noms | `snake_case`, tables au singulier. La table des utilisateurs s'appelle `app_user` (`user` est réservé dans plusieurs SGBD) |
| Clés primaires | `id INT AUTO_INCREMENT` |
| Dates | `DATETIME` en **UTC**, hydratées en `DateTimeImmutable` ; affichage `Africa/Tunis` |
| Énumérations | Stockées en `VARCHAR` avec la valeur de l'énumération PHP (ex. `published`), pas en type `ENUM` MySQL |
| Booléens | `TINYINT` (0/1) avec valeur par défaut |
| Suppression | Comportement explicite sur chaque clé étrangère (§4). Les comptes sont normalement **désactivés** (`is_active`), pas supprimés |
| Positivité (prix, kilométrage) | Validée par l'application ; pas de `CHECK` SQL (voir ADR-014) |

## 2. Tables

Légende : **PK** clé primaire, **UQ** unique, **FK** clé étrangère, `?` nullable.

### `app_user` — comptes (entité `User`)

| Colonne | Type | Remarques |
|---|---|---|
| id | INT | PK |
| email | VARCHAR(180) | **UQ**, stocké en minuscules |
| roles | JSON | rôles stockés (`ROLE_MODERATOR`, `ROLE_ADMIN`) ; `ROLE_USER` et `ROLE_DEALER` sont calculés |
| password | VARCHAR(255) | hash |
| first_name, last_name | VARCHAR(80) | |
| phone? | VARCHAR(20) | |
| is_verified | TINYINT | défaut 0 |
| is_active | TINYINT | défaut 1 |
| last_login_at? | DATETIME | |
| created_at | DATETIME | |
| updated_at? | DATETIME | mis à jour à chaque UPDATE |

### `dealer_profile` — profil concessionnaire (optionnel, 0..1 par utilisateur)

| Colonne | Type | Remarques |
|---|---|---|
| id | INT | PK |
| owner_id | INT | FK `app_user`, **UQ** (un seul profil par utilisateur), CASCADE |
| company_name | VARCHAR(150) | |
| slug | VARCHAR(170) | **UQ** |
| description? | LONGTEXT | |
| phone | VARCHAR(20) | |
| contact_email?, website?, address?, logo_filename? | VARCHAR | |
| city | VARCHAR(80) | |
| tax_identifier? | VARCHAR(30) | matricule fiscal |
| verified_at? | DATETIME | non nul = profil vérifié par l'administration |
| created_at, updated_at? | DATETIME | |

### `brand` et `car_model` — référentiel

`brand` : `id`, `name` VARCHAR(80) **UQ**, `slug` VARCHAR(100) **UQ**, `logo_filename?`, `is_active` (défaut 1).

`car_model` : `id`, `brand_id` FK `brand` (**RESTRICT**), `name` VARCHAR(80), `slug` VARCHAR(100), `is_active` (défaut 1). **UQ** `(brand_id, slug)` : un nom de modèle peut exister chez deux marques (ex. « 308 » chez Peugeot et Citroën), jamais deux fois chez la même.

Marque et modèle sont **désactivés**, pas supprimés, lorsqu'ils ne sont plus proposés.

### `car_listing` — annonces

| Colonne | Type | Remarques |
|---|---|---|
| id | INT | PK |
| owner_id | INT | FK `app_user`, CASCADE |
| car_model_id | INT | FK `car_model`, **RESTRICT** (la marque se déduit du modèle) |
| title | VARCHAR(160) | |
| slug | VARCHAR(190) | dérivé du titre, **non unique** (l'URL utilise `{id}-{slug}`) |
| description | LONGTEXT | |
| price | INT | unités de monnaie entières ; validé > 0 |
| currency | CHAR(3) | défaut `TND` |
| year | SMALLINT | validé entre 1950 et année courante + 1 |
| mileage | INT | km ; validé ≥ 0 |
| fuel_type, transmission, body_type | VARCHAR(20) | énumérations |
| vehicle_condition | VARCHAR(10) | `new` / `used` (colonne nommée ainsi pour éviter le mot `condition`) |
| seller_type | VARCHAR(10) | `private` / `dealer`, fixé à la création d'après le propriétaire |
| color?, doors?, seats?, engine_displacement?, horse_power?, fiscal_horse_power? | | caractéristiques ; `fiscal_horse_power` = chevaux fiscaux (CV) |
| region?, city | VARCHAR(80) | gouvernorat, ville |
| contact_phone? | VARCHAR(20) | |
| status | VARCHAR(20) | défaut applicatif `draft` |
| view_count | INT UNSIGNED | défaut 0 |
| published_at?, sold_at?, expires_at? | DATETIME | |
| created_at, updated_at? | DATETIME | |

Index : `(status, published_at)` pour le catalogue trié par date, `(status, price)` pour le tri par prix, plus les index des clés étrangères.

### `listing_image` — images d'une annonce

`id`, `listing_id` FK `car_listing` (CASCADE), `filename` VARCHAR(255) **UQ**, `position` SMALLINT UNSIGNED (défaut 0), `is_main` (défaut 0), `created_at`. Index `(listing_id, position)`.

Règle « une image principale » : garantie par les méthodes de `CarListing` et par sa règle de validation `validateImages()`. MySQL n'offre pas d'index unique partiel : la base ne l'impose pas (ADR-012).

### `listing_moderation_log` — historique de modération (ajouté)

`id`, `listing_id` FK (CASCADE), `previous_status`, `new_status` VARCHAR(20), `actor_id?` FK `app_user` (**SET NULL**), `comment?` LONGTEXT, `created_at`. Index `(listing_id, created_at)`. Table en ajout seul : une ligne par changement de statut.

### `favorite`

`id`, `user_id` FK (CASCADE), `listing_id` FK (CASCADE), `created_at`. **UQ** `(user_id, listing_id)`.

### `conversation` et `message`

`conversation` : `id`, `listing_id?` FK `car_listing` (**SET NULL**), `buyer_id` FK (CASCADE), `seller_id` FK (CASCADE), `last_message_at`, `buyer_last_read_at?`, `seller_last_read_at?`, `created_at`. **UQ** `(listing_id, buyer_id)` : un acheteur a une seule conversation par annonce. Index `(buyer_id, last_message_at)` et `(seller_id, last_message_at)` pour la boîte de réception.

`message` : `id`, `conversation_id` FK (CASCADE), `sender_id` FK `app_user` (CASCADE), `content` LONGTEXT (limité à 2000 caractères par validation), `created_at`. Index `(conversation_id, created_at)`.

### `report` — signalements

`id`, `listing_id` FK (CASCADE), `reporter_id?` FK (**SET NULL**), `reason` VARCHAR(30), `details?`, `status` VARCHAR(20) (défaut applicatif `open`), `handled_by_id?` FK (**SET NULL**), `handled_at?`, `resolution_note?`, `created_at`. Index `(status, created_at)`.

## 3. Valeurs des énumérations

| Énumération | Valeurs stockées |
|---|---|
| `SellerType` | `private`, `dealer` |
| `ListingStatus` | `draft`, `pending`, `published`, `rejected`, `sold`, `suspended`, `expired` |
| `FuelType` | `petrol`, `diesel`, `hybrid`, `plug_in_hybrid`, `electric`, `lpg` |
| `Transmission` | `manual`, `automatic` |
| `BodyType` | `sedan`, `hatchback`, `suv`, `coupe`, `convertible`, `station_wagon`, `minivan`, `pickup`, `van` |
| `VehicleCondition` | `new`, `used` |
| `ReportReason` | `fraud`, `misleading_information`, `duplicate`, `inappropriate_content`, `already_sold`, `other` |
| `ReportStatus` | `open`, `in_review`, `resolved`, `dismissed` |

Les libellés français sont dans `translations/enums.fr.yaml`.

## 4. Clés étrangères et suppression

| Table.colonne | Référence | ON DELETE | Pourquoi |
|---|---|---|---|
| dealer_profile.owner_id | app_user | CASCADE | Le profil n'a pas de sens sans son compte |
| car_listing.owner_id | app_user | CASCADE | Une annonce appartient à un utilisateur (désactiver plutôt que supprimer en usage normal) |
| car_listing.car_model_id | car_model | **RESTRICT** | Interdit de supprimer un modèle utilisé : on le désactive |
| car_model.brand_id | brand | **RESTRICT** | Idem pour une marque qui a des modèles |
| listing_image.listing_id | car_listing | CASCADE | Les images suivent l'annonce |
| listing_moderation_log.listing_id | car_listing | CASCADE | L'historique suit l'annonce |
| listing_moderation_log.actor_id | app_user | SET NULL | Garder l'historique si le modérateur disparaît |
| favorite.user_id / listing_id | app_user / car_listing | CASCADE | Un favori n'a pas de sens sans l'un ou l'autre |
| conversation.listing_id | car_listing | **SET NULL** | L'échange reste lisible par ses participants après suppression de l'annonce |
| conversation.buyer_id / seller_id | app_user | CASCADE | Une conversation sans l'un de ses participants n'a plus d'objet |
| message.conversation_id | conversation | CASCADE | |
| message.sender_id | app_user | CASCADE | |
| report.listing_id | car_listing | CASCADE | |
| report.reporter_id / handled_by_id | app_user | SET NULL | Conserver le signalement et sa décision |

Ces comportements sont vérifiés par `tests/Integration/Persistence/ReferentialIntegrityTest.php` (requêtes SQL directes, indépendantes des cascades de l'ORM).

## 5. Contraintes d'unicité

| Contrainte | Colonnes |
|---|---|
| Email d'un utilisateur | `app_user.email` |
| Un profil par utilisateur | `dealer_profile.owner_id` |
| Slug de concessionnaire | `dealer_profile.slug` |
| Nom et slug de marque | `brand.name`, `brand.slug` |
| Slug de modèle par marque | `car_model (brand_id, slug)` |
| Fichier image | `listing_image.filename` |
| Un favori par utilisateur et annonce | `favorite (user_id, listing_id)` |
| Une conversation par acheteur et annonce | `conversation (listing_id, buyer_id)` |

Vérifiées par `tests/Integration/Persistence/UniquenessConstraintsTest.php`.

## 6. Évolutions prévues

- **Phase 6** : ajouter les index de recherche (marque/modèle, année, kilométrage, carburant, ville) **après** analyse `EXPLAIN` sur des données réalistes ; éventuel `FULLTEXT` sur titre et description.
- **Phase 10** : table ou compteur de vues et de contacts pour les statistiques ; purge des annonces expirées.
- Un `CHECK (price > 0 AND mileage >= 0)` MySQL pourra être ajouté par migration manuelle (voir ADR-014).

## 7. Mise en place locale

La création de la base et de l'utilisateur MySQL est décrite dans `DEVELOPMENT_GUIDELINES.md` §2.
