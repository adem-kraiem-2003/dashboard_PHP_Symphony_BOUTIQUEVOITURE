# AUTOVISION — Guide de développement

## 1. Conventions de code

Le code est au **niveau du cours** (décision 10 de `ARCHITECTURE.md`) : un contrôleur, un repository, une entité Doctrine, un gabarit Twig. Modèle à suivre : `GUIDE_DE_LECTURE.md`.

| Sujet | Règle |
|---|---|
| Langage | Noms de classes, de méthodes et de variables en **anglais** ; commentaires, textes affichés et documentation en **français** |
| Style | `declare(strict_types=1);` dans chaque fichier PHP, types de paramètres et de retour |
| Contrôleurs | Une classe par thème ; ils lisent un repository, vérifient les droits (`if` + `createAccessDeniedException()`), appellent `render()` ou redirigent |
| Entités | Attributs `#[ORM\...]` et `#[Assert\...]` (messages de validation en français, dans l'entité) ; propriétés `?type = null` |
| Formulaires | Les champs Symfony sont déclarés dans les contrôleurs ; les champs temporaires (mot de passe en clair, photos) ne sont pas enregistrés dans l'entité |
| Textes | Écrits directement dans Twig ou dans le contrôleur (messages flash) ; pas de fichiers de traduction |
| Nouveauté | Pas de service, de voter, d'exception métier ni de classe de saisie sans en parler avant : une petite répétition lisible vaut mieux qu'une abstraction |
| Dates | Stockées en UTC ; fuseau d'affichage uniquement dans Twig |
| Code incomplet | Interdit sans signalement : ce qui n'est pas fait est écrit dans `ROADMAP.md` |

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
php bin/console lint:twig templates
php bin/console lint:container
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n   # EFFACE la base de dev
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

Trois comptes sont créés par `AppFixtures` : `admin@`, `seller@` et `buyer@` + `autovision.test`. Le mot de passe du compte administrateur est défini par la constante `AppFixtures::DEV_PASSWORD`. Les annonces et commandes de démonstration sont également ajoutées au premier chargement. Les fixtures ne sont pas destinées à la production.

`admin@` ouvre l'administration (`/admin`). Utilisez `doctrine:fixtures:load --env=dev --append -n` pour ajouter les données de démonstration sans purger les données existantes.

## 3. Migrations

1. Modifier l'entité, puis `php bin/console make:migration`.
2. **Relire le SQL généré** : un `DROP` inattendu signale souvent une erreur de mapping.
3. Appliquer (`migrate`), puis tester le retour arrière (`migrate prev`) et la réapplication.
4. **Ne jamais modifier une migration déjà appliquée ailleurs** : en créer une nouvelle.
5. Une migration = un changement cohérent ; les données sont migrées dans la même migration que le schéma qui les concerne.
6. Les valeurs des listes étant des `VARCHAR`, en ajouter une ne demande pas de migration de schéma.

## 4. Vérification (pas de tests automatiques)

Les tests automatiques ont été retirés le 24/11/2026 pour revenir au niveau du cours ; ils existent dans l'étiquette git `v1-complete` (539 tests). On vérifie donc à la main, avec le serveur de développement et les comptes des fixtures :

- `lint:twig`, `lint:container` et `doctrine:schema:validate` passent ;
- parcours visiteur : accueil, catalogue avec filtres, fiche, inscription, connexion ;
- parcours membre : consulter et commander des voitures, voir ses commandes, modifier son profil ;
- parcours administrateur : publier, refuser avec un message, marques et modèles ;
- contrôles d'accès : un membre reçoit **403** sur `/admin` et sur l'annonce d'un autre ; un visiteur est renvoyé à la connexion pour `/compte`.

## 5. Checklist de sécurité (à parcourir à chaque fonctionnalité)

- [ ] Toute action sur une ressource vérifie le **propriétaire** dans le contrôleur (`createAccessDeniedException()`), pas seulement par le masquage d'un bouton.
- [ ] Tout formulaire et toute action qui modifie l'état est protégé par **CSRF**.
- [ ] Les entrées sont validées côté serveur (contraintes) ; les sorties Twig sont échappées (pas de `|raw` sans justification écrite).
- [ ] Les uploads : type MIME détecté côté serveur, liste blanche, taille et nombre limités, nom généré, ré-encodage, pas d'exécution de scripts.
- [ ] Aucune requête SQL construite par concaténation de chaînes ; paramètres liés uniquement.
- [ ] Les identifiants numériques d'URL ne suffisent jamais à autoriser : on vérifie le propriétaire ou la participation.
- [ ] Les messages d'erreur n'exposent ni trace, ni chemin, ni détail SQL.
- [ ] Aucun secret dans le dépôt (`.env.local`, clés, mots de passe).
- [ ] Les nouvelles routes sont couvertes par `access_control` ou par un contrôle dans le contrôleur.
- [ ] Aucun lien vers une page qui n'existe pas (parcourir les liens de l'en-tête, du pied de page et du menu mobile).
- [ ] Une action qui modifie l'état se fait en **POST** avec le jeton `csrf_token('submit')` (voir `partials/_post_button.html.twig`).
- [ ] Aucune affirmation chiffrée ou commerciale (délais, nombre d'acheteurs, gratuité, commissions) sans donnée réelle confirmée par le porteur du projet.
- [ ] Les données personnelles (email, téléphone) ne sont pas journalisées ni exposées inutilement.

## 6. Git

- La version complète avant simplification est dans l'étiquette **`v1-complete`** (commit « Version complète avant simplification ») ; le travail de simplification est sur la branche `simplification`. Revenir en arrière : `git checkout v1-complete`.
- Commits petits, au présent, en anglais (`Add listing edit form`, `Fix main image promotion`).
- Pas de commit de `vendor/`, `var/`, `.env.local`, `public/uploads/`, `public/media/` (déjà dans `.gitignore`).
- `composer.lock` est versionné.

## 7. Définition de « terminé »

Une tâche est terminée quand : le code est typé et relu ; `lint:twig`, `lint:container` et `doctrine:schema:validate` passent ; le parcours concerné a été fait dans le navigateur ; la migration éventuelle est relue ; la documentation concernée est à jour ; ce qui n'est pas fait est écrit dans `ROADMAP.md`.
