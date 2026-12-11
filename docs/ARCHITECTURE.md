# AUTOVISION : architecture

Application automobile réservée à l'administration. Les comptes clients sont conservés comme données et restent liés à l'historique des commandes ; seuls les administrateurs peuvent ouvrir une session.

## 1. Pile technique

| Élément | Choix |
|---|---|
| Framework | Symfony 7.4 LTS, monolithe |
| Langage | PHP 8.3 ou plus (8.5 en local) |
| Base | MySQL 8.0, Doctrine ORM 3, migrations |
| Vues | Twig ; texte écrit directement dans les gabarits (pas de fichiers de traduction) |
| Front | AssetMapper (pas de Node) ; CSS à la main ; JavaScript limité aux interactions de l'administration |
| Icônes | Symfony UX Icons (jeu MDI, fichiers locaux) |
| Sécurité | Symfony Security : `form_login` avec jeton CSRF, accès `ROLE_ADMIN` |

## 2. Le trajet d'une page

```
Navigateur → Route (#[Route]) → Contrôleur → Repository / Entité (base) → render(gabarit Twig) → page HTML
```

## 3. Structure du code

```
src/
├── Controller/
│     SecurityController      /, /connexion, /deconnexion
│     Admin/CarController     /admin (liste, ajout, modification, disponibilité)
│     Admin/UserController   /admin/utilisateurs (liste, activation/désactivation)
│     Admin/OrderController  /admin/commandes (liste, création, détails, traitement)
│     Admin/CatalogController /admin/marques (marques et modèles)
├── Entity/       User, Brand, CarModel, CarListing, ListingImage, CarOrder
├── Repository/   CarListing, CarOrder, User, Brand, CarModel
├── Service/      ListingPhotoStorage (photos)
├── Twig/         FormatExtension (filtre `grouped`)
├── Catalog/      ReferenceCatalogue (marques et listes de choix des voitures)
├── Support/      Slug
└── DataFixtures/ AppFixtures (données `dev`/`test`)
```

## 4. Sécurité

| Sujet | Mécanisme |
|---|---|
| Mots de passe | `password_hashers: auto` ; en session, seule une empreinte courte du hash est gardée (`User::__serialize`) |
| Connexion | `form_login` avec jeton CSRF (`config/packages/security.yaml`) |
| Rôles | Le `UserChecker` refuse l'authentification des comptes sans `ROLE_ADMIN` ; `/admin` exige également ce rôle |
| Commandes | L'administrateur sélectionne un client existant et une voiture publiée ; les commandes commencent en attente |
| Cohérence des commandes | Une acceptation verrouille la voiture et ne réussit que si elle est encore publiée ; la voiture passe alors à `sold`. L'annulation ne modifie pas l'historique ni la disponibilité |
| Comptes désactivés | `UserChecker` empêche un compte désactivé de se connecter ; les clients restent consultables et liés aux commandes |
| Boutons d'action | Les changements sont envoyés en POST avec un jeton CSRF vérifié dans le contrôleur |
| Photos envoyées | Une photo principale peut être ajoutée par l'administrateur ; type et taille vérifiés, puis image réécrite en WebP |
| Textes affichés | Twig échappe tout par défaut |
| Fixtures | Bundle chargé seulement en `dev`/`test`, garde d'environnement dans `AppFixtures`, jeux idempotents à utiliser avec `--append` |

## 5. Décisions

| N° | Décision | Pourquoi |
|---|---|---|
| 1 | Monolithe Symfony + Twig | Demande du projet ; pas de client séparé |
| 2 | MySQL, valeurs de choix stockées en `VARCHAR` | Ajouter une valeur ne demande pas de migration |
| 3 | Prix en entiers (TND) | Un prix de voiture n'a pas de millimes ; pas de flottants |
| 4 | AssetMapper, pas de Webpack | Pas de chaîne de build pour un front rendu par Twig |
| 5 | Dates en UTC, affichage en heure de Tunis | Pas d'ambiguïté en base |
| 6 | Les clients sont des enregistrements, pas des acteurs de connexion | Ils restent sélectionnables par l'administrateur et liés à l'historique |
| 7 | Une marque ou un modèle se désactive, ne se supprime pas | Les voitures qui l'utilisent restent valides (clés étrangères `RESTRICT`) |
| 8 | Une commande enregistre le client, la voiture, la date et un statut simple | Pas de paiement en ligne ; l'administration gère son cycle de vie |
| 9 | Les voitures sont créées et modifiées par l'administrateur | Les parcours publics et membres ne font plus partie de l'application |
| 10 | Les contrôleurs et formulaires restent directs | Pas d'API ni de services métier supplémentaires |

## 6. Limites connues du poste de développement

- `upload_max_filesize=2M`, `post_max_size=8M`, `memory_limit=128M` dans `C:\php\php.ini` : trop bas pour plusieurs photos. Le serveur de développement du projet les relève lui-même (`-d upload_max_filesize=12M -d post_max_size=64M -d memory_limit=256M`, voir `.claude/launch.json`). **En production**, régler au moins ces valeurs.
- La base de développement est une copie privée de MySQL 8.0.44 sur le port 3307 (voir `DEVELOPMENT_GUIDELINES.md` §2.2).
