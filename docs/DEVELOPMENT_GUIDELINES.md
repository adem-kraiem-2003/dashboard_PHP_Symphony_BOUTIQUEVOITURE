# AUTOVISION — Guide de développement

## 1. Conventions de code

| Sujet | Règle |
|---|---|
| Langage | Code, noms de classes, commentaires et messages de commit **en anglais** ; interface utilisateur, traductions et documentation **en français** |
| Style | PSR-12, `declare(strict_types=1);` dans chaque fichier PHP, types de paramètres et de retour partout |
| Noms | Explicites, sans abréviation obscure (`ListingModerationService`, pas `LMS`) |
| Classes | `final` par défaut pour les services, validateurs et exceptions ; une entité n'est jamais `final` (proxys Doctrine) |
| Contrôleurs | Fins : valider l'entrée, appeler un service, choisir la réponse. Aucune règle métier |
| Entités | Gardiennes de leurs invariants (constructeur valide, méthodes de domaine) ; pas de logique d'infrastructure |
| Services | Une responsabilité, dépendances injectées par le constructeur |
| Style | **Hybride** (ADR-023) : modèle complet, fonctionnalités dans le style du cours (contrôleur + dépôt + `FormType` + Twig). Modèle à suivre et règles : `GUIDE_DE_LECTURE.md` §5 |
| Formulaires | Une classe `FormType` par formulaire, remplissant un petit objet de saisie, pas l'entité (ADR-015) |
| Duplication | Une aide partagée courte quand la même règle sert à plusieurs endroits (`Slug`). Une petite répétition lisible vaut mieux qu'une abstraction : pas de trait ni de classe générique pour 5 lignes |
| Dates | Toujours UTC en base et en code ; fuseau d'affichage uniquement dans Twig |
| Code incomplet | Interdit sans signalement : un `TODO` doit renvoyer à une phase de `ROADMAP.md` |

## 2. Poste de développement (Windows)

### 2.1 Prérequis

PHP 8.3+ (extensions `intl`, `mbstring`, `pdo_mysql`, `gd`, `fileinfo`, `openssl`, `zip`, `curl`), Composer 2, MySQL 8.0, git.

### 2.2 MySQL : base et utilisateur

À exécuter une fois, en `root`, depuis MySQL Shell, MySQL Workbench ou `mysql` :

```sql
CREATE USER 'autovision'@'localhost' IDENTIFIED BY '<choisir_un_mot_de_passe_de_dev>';
CREATE DATABASE autovision      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE autovision_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON autovision.*      TO 'autovision'@'localhost';
GRANT ALL PRIVILEGES ON autovision_test.* TO 'autovision'@'localhost';
```

Si le service Windows `MySQL80` est enregistré mais que MySQL ne démarre pas (binaires manquants), réparer ou réinstaller « MySQL Server 8.0 » avec MySQL Installer, puis démarrer le service.

**Sur le poste de développement actuel**, MySQL officiel étant cassé, la base tourne depuis une copie privée extraite de l'installateur Oracle déjà présent (`C:\ProgramData\MySQL\MySQL Installer for Windows\Product Cache\mysql-8.0.44-winx64.msi`, signature vérifiée) :

| Élément | Valeur |
|---|---|
| Dossier | `C:\Users\Gigabyte\AutovisionDev` (programmes dans `mysql-pkg`, données dans `data`, réglages dans `my.ini`) |
| Port | **3307**, adresse 127.0.0.1 seulement |
| Mot de passe de `root` | dans `AutovisionDev\root-password.txt` (hors du projet) |
| Utilisateur de l'application | `autovision`, mot de passe aléatoire écrit seulement dans `.env.local` et `.env.test.local` |

Démarrer la base (elle ne se lance pas toute seule au démarrage de Windows) :

```powershell
Start-Process -FilePath "C:\Users\Gigabyte\AutovisionDev\mysql-pkg\PFiles64\MySQL\MySQL Server 8.0\bin\mysqld.exe" -ArgumentList '--defaults-file="C:\Users\Gigabyte\AutovisionDev\my.ini"','--console' -WindowStyle Hidden
```

L'arrêter proprement :

```powershell
$env:MYSQL_PWD = Get-Content "C:\Users\Gigabyte\AutovisionDev\root-password.txt"; & "C:\Users\Gigabyte\AutovisionDev\mysql-pkg\PFiles64\MySQL\MySQL Server 8.0\bin\mysqladmin.exe" -u root -h 127.0.0.1 -P 3307 shutdown; Remove-Item Env:MYSQL_PWD
```

Premier démarrage d'une migration : environ 30 secondes sous Windows, c'est normal.

### 2.3 Variables d'environnement

`.env` contient une valeur d'exemple (`DATABASE_URL` avec `!ChangeMe!`) et est versionné. Les vraies valeurs vont dans des fichiers **ignorés par git** :

| Fichier | Chargé en | Contenu |
|---|---|---|
| `.env.local` | dev | `DATABASE_URL="mysql://autovision:<mot_de_passe>@127.0.0.1:3307/autovision?serverVersion=8.0.44&charset=utf8mb4"` (port 3306 pour un MySQL installé normalement) |
| `.env.test.local` | test | **la même ligne** `DATABASE_URL` |

Symfony ne charge pas `.env.local` en environnement de test, d'où le second fichier. En test, le suffixe `_test` est ajouté automatiquement au nom de base (`autovision_test`).

Ne jamais mettre de mot de passe réel dans `.env`, dans un test ou dans la documentation.

### 2.4 Installation et commandes courantes

```powershell
composer install
php -d upload_max_filesize=12M -d post_max_size=64M -d memory_limit=256M -S 127.0.0.1:8010 -t public   # serveur de développement
php bin/console lint:container
php bin/console lint:yaml config translations
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n   # EFFACE la base de dev
php bin/phpunit --testsuite unit
php bin/phpunit                              # unit + integration (MySQL requis)
```

### 2.5 Médias de la page d'accueil (hors git)

Les images du film du hero et les photos d'exemple ne sont pas versionnées (`.gitignore`). Sans elles, la page fonctionne : le hero devient statique et les cartes d'exemple n'ont pas de photo. Pour les recréer sur un nouveau poste :

- film : commandes de `STORYBOARD_PROMPTS.md` §9.1, à partir de la vidéo source ;
- photos d'exemple (`public/media/demo/listing-1.webp` à `listing-6.webp`, `seller.webp`) : à copier depuis un poste qui les a, ou à remplacer par d'autres photos 960 px de large.

Serveur de développement : `.claude/launch.json` le déclare sur le **port 8010** (le port 8000 est souvent pris par un autre serveur de la machine) et avec des limites d'envoi relevées, car celles de `php.ini` (2 Mo par fichier, 8 Mo par requête) ne suffisent pas pour des photos. Même commande à la main :

```powershell
php -d upload_max_filesize=12M -d post_max_size=64M -d memory_limit=256M -S 127.0.0.1:8010 -t public
```

Il sert correctement les fichiers d'AssetMapper.

**Photos des annonces** : les photos envoyées par les membres sont écrites dans `public/uploads/listings/` (ignoré par git, comme les photos de démonstration) sous un nom aléatoire en `.webp`. Les tests écrivent dans `var/test-uploads/listings/` et le nettoient. Pour retirer une annonce de test de la base de développement, supprimer sa ligne (`DELETE FROM car_listing WHERE ...` : les lignes d'images partent avec) **et** ses fichiers ; `doctrine:fixtures:load` remet la base de départ mais ne supprime pas les fichiers envoyés.

### 2.6 Comptes de développement (fixtures)

Cinq comptes sont créés par `AppFixtures` : `admin@`, `moderator@`, `seller@`, `buyer@`, `dealer@` + `autovision.test`. Ils partagent le mot de passe défini par la constante `AppFixtures::DEV_PASSWORD`, qui ne protège qu'une base locale. Ne jamais charger les fixtures en production.

`admin@` ouvre toute l'administration (`/admin`, dont la liste des comptes) ; `moderator@` ouvre `/admin` sans la liste des comptes ; `dealer@` ouvre l'espace pro. Après une série d'essais dans le navigateur (annonces publiées ou refusées, comptes désactivés), `doctrine:fixtures:load -n` remet la base de départ.

Les fixtures créent aussi 18 annonces (12 publiées) et **copient six photos de démonstration** de `public/media/demo/` vers `public/uploads/listings/` (dossier ignoré par git). Sans ces photos de démonstration, les annonces s'affichent sans image.

Recharger les données (efface la base de développement) :

```powershell
php bin/console doctrine:fixtures:load -n
```

## 3. Migrations

1. Modifier l'entité, puis `php bin/console make:migration`.
2. **Relire le SQL généré** : un `DROP` inattendu signale souvent une erreur de mapping.
3. Appliquer (`migrate`), puis tester le retour arrière (`migrate prev`) et la réapplication.
4. **Ne jamais modifier une migration déjà appliquée ailleurs** : en créer une nouvelle.
5. Une migration = un changement cohérent ; les données sont migrées dans la même migration que le schéma qui les concerne.
6. Les valeurs d'énumération étant des `VARCHAR`, en ajouter une ne demande pas de migration de schéma.

## 4. Tests

| Suite | Dossier | Base requise | Rôle |
|---|---|---|---|
| `unit` | `tests/Unit` | Non | Règles pures : énumérations, entités, validateurs |
| `integration` | `tests/Integration` | `Validation/` : non ; `Persistence/` : **oui** | Mapping des contraintes, schéma réel, unicité, suppression en cascade |

- Chaque test est isolé par une transaction annulée (`dama/doctrine-test-bundle`).
- `tests/Support/ModelFactory.php` construit des entités valides en mémoire ; `tests/Integration/PersistenceTestCase.php` fournit les aides pour la base.
- `phpunit.dist.xml` échoue sur toute dépréciation, notice ou avertissement : les corriger, ne pas les masquer.
- Toute règle métier nouvelle arrive **avec** son test ; toute correction de bug avec un test qui l'aurait détecté.
- Les tests fonctionnels (`tests/Functional`) font de vraies requêtes HTTP : pages, accès par rôle, formulaires, liens. `PageAccessTest` vérifie l'accès par rôle de chaque page et l'absence de lien mort ; chaque fonction a son fichier (`ListingPublishingTest`, `ListingEditTest`, `AdminTest`, `MessagingTest`...) et les aides communes sont dans `FunctionalTestCase` (client avec l'en-tête `Origin` exigé par le jeton CSRF, comptes, annonces dans un statut donné).
- Une entité créée avant une requête n'est plus connue du gestionnaire d'entités de l'application après celle-ci (l'application est reconstruite à chaque requête) : dans un test, passer par les aides de `FunctionalTestCase` (`currentEm()`, `reload()`, `change()`), qui retrouvent l'entité par son identifiant.

## 5. Checklist de sécurité (à parcourir à chaque fonctionnalité)

- [ ] Toute action sur une ressource passe par un **Voter** (propriétaire ou rôle), pas seulement par le masquage d'un bouton.
- [ ] Tout formulaire et toute action qui modifie l'état est protégé par **CSRF**.
- [ ] Les entrées sont validées côté serveur (contraintes) ; les sorties Twig sont échappées (pas de `|raw` sans justification écrite).
- [ ] Les uploads : type MIME détecté côté serveur, liste blanche, taille et nombre limités, nom généré, ré-encodage, pas d'exécution de scripts.
- [ ] Aucune requête SQL construite par concaténation de chaînes ; paramètres liés uniquement.
- [ ] Les identifiants numériques d'URL ne suffisent jamais à autoriser : on vérifie le propriétaire ou la participation.
- [ ] Les messages d'erreur n'exposent ni trace, ni chemin, ni détail SQL.
- [ ] Aucun secret dans le dépôt (`.env.local`, `.env.test.local`, clés, mots de passe).
- [ ] Les nouvelles routes sont couvertes par `access_control` ou un Voter.
- [ ] Aucun lien vers une page qui n'existe pas : une fonction à venir est un `<button>` ou un `<form>` avec `data-soon`. Quand la fonction est livrée, retirer `data-soon` et le remplacer par la vraie route (test `HomeControllerTest::testPageHasNoDeadLinks`).
- [ ] Un droit qui peut être retiré (rôle, désactivation) se vérifie à **chaque requête** : `User::isEqualTo` ferme la session d'un compte dont le rôle, le mot de passe ou l'état a changé.
- [ ] Une action qui modifie l'état se fait en **POST** avec le jeton `csrf_token('submit')` (voir `partials/_post_button.html.twig`) ; une redirection « retour » n'accepte qu'une adresse **du même site** (`LocalRedirect::backPath`) ou un nom de route d'une liste fermée, jamais une adresse envoyée par le client.
- [ ] Aucune affirmation chiffrée ou commerciale (délais, nombre d'acheteurs, gratuité, commissions) sans donnée réelle confirmée par le porteur du projet.
- [ ] Les données personnelles (email, téléphone) ne sont pas journalisées ni exposées inutilement.

## 6. Git

- Une branche par phase ou fonctionnalité ; commits petits, au présent, en anglais (`Add ListingVoter`, `Fix main image promotion`).
- Pas de commit de `vendor/`, `var/`, `.env.local`, `.env.test.local` (déjà dans `.gitignore`).
- `composer.lock` est versionné.
- Ajouter `public/uploads/` au `.gitignore` en Phase 4.

## 7. Définition de « terminé »

Une tâche est terminée quand : le code est typé et relu ; `lint:container` et `lint:yaml` passent ; les tests (nouveaux et existants) passent sans dépréciation ; la migration éventuelle est relue et réversible ; la documentation concernée est à jour ; ce qui n'est pas fait est écrit dans `ROADMAP.md`.
