# AUTOVISION — Architecture

## 1. Stack et versions auditées

État mesuré le 21/11/2026 sur le poste de développement (Windows 11).

| Composant | Version | Remarque |
|---|---|---|
| PHP | 8.5.11 (NTS, x64) | Exigence projet : 8.3+ ; `composer.json` : `>=8.2` (minimum de Symfony 7.4) |
| Composer | 2.10.3 | |
| Symfony | **7.4.23 (LTS)** | Fin de maintenance 11/2028, fin de vie 11/2029 |
| Doctrine ORM / DBAL | 3.8.0 / 4.6.0 | DoctrineBundle 3.4, MigrationsBundle 4.0 |
| Twig | 3.30.0 | |
| AssetMapper | 7.4 | importmap, sans étape de build Node (ADR-008) |
| Symfony UX Icons | 3.7 | icônes SVG stockées dans `assets/icons/` (jeu MDI, ADR-019) |
| GSAP + ScrollTrigger | 3.15.1 | via importmap, page d'accueil uniquement |
| Three.js | 0.187.0 | via importmap, chargé à la demande (couche décorative) |
| Police | Archivo variable 5.3.0 | auto-hébergée (`assets/fonts/`, licence OFL), axes largeur et graisse |
| PHPUnit | 13.4.8 | + `dama/doctrine-test-bundle` 8.8 (isolation des tests par transaction) |
| MySQL | 8.0 | Version cible `8.0.44` (service Windows `MySQL80`) |
| Node.js | installé | Non requis en Phase 1 ; le front visé n'a pas d'étape de build (voir ADR-008) |

Extensions PHP actives utiles : `intl`, `mbstring`, `pdo_mysql`, `gd`, `fileinfo`, `openssl`, `zip`, `curl`, `opcache`. Désactivées : `pdo_sqlite`, `sodium`.

Absents : Symfony CLI et Docker. Le serveur de développement est `php -S 127.0.0.1:8000 -t public` ; les recettes Docker de Flex sont désactivées (`extra.symfony.docker = false`).

## 2. Principes

1. **Monolithe Symfony** rendu côté serveur avec Twig. Pas de SPA ni d'API séparée tant qu'un besoin concret ne le justifie pas.
2. **La logique métier ne vit pas dans les contrôleurs.** Les règles qui protègent la cohérence d'une entité sont dans l'entité ; les opérations qui orchestrent plusieurs objets ou la base sont dans des services.
3. **Autorisations centralisées** dans des Voters, jamais dans les gabarits seuls.
4. **Enregistrer ce qui est vrai.** Pas de fonctionnalité simulée : ce qui n'est pas fait est listé dans `ROADMAP.md`.

## 3. Couches et arborescence

```
src/
├── Controller/                    fin : reçoit la requête, appelle un dépôt ou un service, rend une vue
│                                  HomeController, ListingController (catalogue, fiche), SecurityController
│                                  (connexion), RegistrationController, AccountController, ProfileController,
│                                  SellController (publier, modifier, envoyer, vendue, supprimer),
│                                  AdminController, AdminCatalogueController, ReportController,
│                                  FavoriteController, CompareController, DealerController, ProController,
│                                  MessageController, HelpController
├── Service/                       HeroMedia (fichiers du hero), ListingPhotoStorage (photos), CompareList
│                                  (comparateur en session) ; pas de service par fonction : voir ADR-023
├── Catalog/                       ReferenceCatalogue : marques, modèles et paliers de budget de référence
├── Twig/                          FormatExtension : filtre `grouped` (520 000)
├── Form/                          RegistrationType + RegistrationData (le formulaire remplit un petit objet,
│                                  pas l'entité : voir ADR-015)
├── Security/                      UserChecker (compte désactivé refusé), ListingVoter, ConversationVoter
├── Entity/                        modèle de données, règles de validation et d'invariants ← Phase 1
├── Enum/                          énumérations traduisibles (méthode `trans()`)         ← Phase 1
├── Repository/                    requêtes (racines d'agrégats)                         ← Phase 1
├── Exception/                     exceptions métier                                     ← Phase 1
├── Support/                       utilitaires transverses (Slug)            ← Phase 1
└── DataFixtures/                  données de développement                  ← Phase 1
```

Les dossiers sont créés quand ils ont un contenu. Les contrôleurs, services, formulaires et Voters arrivent avec les phases qui en ont besoin.

### 3.1 Agrégats

| Racine | Contient | Accès |
|---|---|---|
| `User` | `DealerProfile` (optionnel) | `UserRepository` |
| `CarListing` | `ListingImage`, `ListingModerationLog` | `CarListingRepository` |
| `Conversation` | `Message` | `ConversationRepository` |
| `Brand` | `CarModel` (référence aussi utilisée par `CarListing`) | `BrandRepository`, `CarModelRepository` |
| `Favorite`, `Report` | — | `FavoriteRepository`, `ReportRepository` |

`ListingImage`, `ListingModerationLog` et `Message` n'ont pas de repository propre : on y accède par leur racine. Un repository sera ajouté seulement le jour où une requête transversale en aura besoin.

### 3.2 Services métier prévus

| Service | Responsabilité | Phase |
|---|---|---|
| `ListingService` | Créer, modifier, soumettre, marquer vendue ; vérifie les règles avant `changeStatus()` | 4 |
| `ImageUploadService` | Valider, renommer, ré-encoder et ranger les images | 4 |
| `ListingModerationService` | Valider, refuser (avec motif), suspendre, réactiver ; écrit l'historique | 5 |
| `SearchService` | Filtres, tri, pagination du catalogue (requêtes Doctrine) | 6 |
| `FavoriteService` | Ajouter / retirer un favori (idempotent) | 7 |
| `MessagingService` | Ouvrir une conversation, envoyer, marquer comme lu | 7 |

## 4. Sécurité

| Sujet | Mécanisme |
|---|---|
| Mots de passe | `password_hashers: auto`, rehash automatique (`UserRepository::upgradePassword`) ; en session, seul un condensé `crc32c` du hash est conservé (`User::__serialize`) |
| Authentification | `form_login` + CSRF + `remember_me` + `UserChecker` (compte désactivé) + limitation des tentatives (`login_throttling`) ; **pas** de mot de passe oublié ni de vérification d'e-mail pour le moment (ADR-037) |
| Rôles | `ROLE_USER` (toujours), `ROLE_MODERATOR`, `ROLE_ADMIN` stockés ; `ROLE_DEALER` **dérivé** du profil ; hiérarchie `ADMIN > MODERATOR > USER` |
| Autorisations | Voters : `ListingVoter` (`LISTING_MANAGE` : modifier, envoyer, marquer vendue, supprimer — **le propriétaire seulement** ; les modérateurs agissent par le back-office, avec leur rôle), `ConversationVoter` (`CONVERSATION_PARTICIPATE` : l'acheteur et le vendeur seulement, pas même un administrateur). Pas de voter pour le profil pro : les pages `/compte/pro` ne lisent que le profil du membre connecté |
| CSRF | Jeton sur tous les formulaires et sur les actions modifiant l'état (suppression, favori, etc.) |
| Validation | Contraintes sur les entités et DTO ; validation serveur obligatoire quel que soit le contrôle côté navigateur |
| Uploads (Phase 4) | Type MIME détecté côté serveur (`fileinfo`), liste blanche JPEG/PNG/WebP, taille et nombre limités, nom généré (jamais celui du client), ré-encodage GD pour supprimer EXIF et charges cachées, dossier sans exécution de scripts |
| Conversations | Une conversation n'est jamais adressée sans vérification `isParticipant()` ; messages limités à 2000 caractères |
| Anti-abus (Phase 10) | Limitation de débit sur connexion, messages et signalements |
| Erreurs | Pages 404/403/500 sobres, sans trace ni détail technique en production |
| Secrets | `.env` contient des **valeurs d'exemple** ; les vrais secrets sont dans `.env.local` et `.env.test.local` (ignorés par git) |

## 5. Front-end

État au 22/11/2026 : la page d'accueil est construite (en avance sur les Phases 3 et 8) d'après la maquette Google Stitch.

| Élément | Implémentation |
|---|---|
| Gabarits | `templates/base.html.twig` (en-tête, pied de page, barre mobile, notification) ; `templates/partials/` ; une partielle par section dans `templates/home/` |
| Styles | `assets/styles/app.css` (jetons et composants communs) ; `assets/styles/home.css` (page d'accueil seulement) |
| Scripts | `assets/app.js` (toutes les pages) ; point d'entrée `assets/home.js` (accueil) qui charge `assets/home/*.js` |
| Hero | film piloté par le scroll : séquence d'images dessinée sur un `<canvas>` (`frame-sequence.js`), timeline GSAP scrubée par ScrollTrigger (`hero.js`), section épinglée sur 3 hauteurs d'écran (ADR-017) |
| Three.js | poussière lumineuse sur le film (`hero-particles.js`), chargée par `import()` après le premier rendu, sur ordinateur seulement (pointeur fin, WebGL, pas de mouvement réduit ni d'économiseur de données) |
| Textes | `translations/messages.fr.yaml` ; nombres formatés par le filtre Twig `grouped` (`App\Twig\FormatExtension`) |
| Fonctions à venir | attribut `data-soon` (ADR-021) |

Dégradations prévues (toutes testées ou vérifiées dans le navigateur, sauf mention) :

- **sans JavaScript** : image fixe du plan final, tous les textes visibles, aucun mot animé ;
- **mouvement réduit** ou **économiseur de données** : même image fixe, pas d'épinglage (logique en place, non vérifiée dans un navigateur réel) ;
- **fichiers du film absents** (poste neuf, voir `DEVELOPMENT_GUIDELINES.md`) : hero statique, sans requête vers des fichiers manquants ;
- **script en échec** : un filet CSS révèle les textes après 3 s.

## 6. Internationalisation

- `default_locale: fr`, `enabled_locales: [fr]`, repli `fr`.
- Libellés des énumérations : `translations/enums.fr.yaml` (clé `<enum_en_snake_case>.<valeur>`, par exemple `fuel_type.petrol`), lus par la méthode `trans()` écrite dans chaque énumération. Un test vérifie que chaque cas d'énumération a un libellé.
- Messages de validation propres au projet : `translations/validators.fr.yaml`.
- Ajouter une langue = ajouter des fichiers `*.xx.yaml` et activer la locale ; aucun changement du modèle.

## 7. Journal des décisions (ADR)

| N° | Décision | Justification | Statut |
|---|---|---|---|
| 001 | Monolithe Symfony + Twig | Demande du projet ; une API séparée n'apporte rien tant qu'il n'y a pas de client distinct | Appliqué |
| 002 | MySQL 8.0, énumérations stockées en `VARCHAR` (pas de type `ENUM` MySQL) | Ajouter une valeur d'énumération ne demande pas de migration `ALTER`, et le modèle reste portable | Appliqué |
| 003 | Identifiants entiers auto-incrémentés | Simples et performants. Les URL publiques d'annonces exposent l'id (`/annonces/{id}-{slug}`) : acceptable car ces pages sont publiques ; aucune donnée privée n'est adressée sans Voter | Appliqué |
| 004 | Prix en entier (unités de TND), devise dans une colonne `currency` | Un prix de voiture n'a pas de millimes ; évite les flottants. La colonne prépare l'international | Appliqué |
| 005 | Invariants dans l'entité (machine d'états, image principale, conversation) ; les services orchestrent | Règles testables sans base ni framework | Appliqué |
| 006 | Entité `ListingModerationLog` ajoutée | Réalise la règle « historique de modération » sans écraser l'information | Appliqué |
| 007 | `ROLE_DEALER` dérivé du profil, non stocké | Une seule source de vérité : impossible d'avoir le rôle sans profil | Appliqué |
| 008 | AssetMapper plutôt que Webpack/Vite | Pas de chaîne de build à maintenir pour un front rendu par Twig | Appliqué (22/11/2026) |
| 009 | Tests : suites `unit` (sans base) et `integration` (MySQL, isolation par transaction avec DAMA) | Retour rapide sur la logique pure ; schéma réel vérifié sur MySQL | Appliqué |
| 010 | Repositories pour les racines d'agrégats uniquement | Évite des fichiers vides | Appliqué |
| 011 | Dates en UTC (le noyau fixe `date_default_timezone_set('UTC')`), affichage `Africa/Tunis` | Pas d'ambiguïté d'heure d'été ni de fuseau en base | Appliqué |
| 012 | Une image principale par annonce garantie par l'entité (`addImage`, `setMainImage`, `removeImage`) et par la règle `CarListing::validateImages()`, pas par la base | MySQL n'a pas d'index unique partiel ; l'entité est le point d'entrée unique | Appliqué |
| 013 | `Conversation.listing` en `SET NULL` à la suppression | L'historique des échanges survit à la suppression d'une annonce | Appliqué |
| 014 | Contraintes positives (prix, kilométrage) par validation, pas par `CHECK` SQL | Doctrine ne gère pas les `CHECK` ; la validation serveur couvre les chemins applicatifs. Un `CHECK` MySQL 8 pourra être ajouté en migration manuelle | Appliqué |
| 015 | Les entités ne servent pas de modèle de formulaire ; des DTO seront créés avec les formulaires | Les constructeurs d'entités exigent des valeurs valides | Décidé, Phase 4 |
| 016 | Table `app_user` (et non `user`) | `user` est un mot réservé dans plusieurs SGBD ; évite les problèmes de portabilité | Appliqué |
| 017 | Hero piloté par le scroll avec une **séquence d'images sur canvas** (217 images WebP, 4,4 Mo), pas une balise `<video>` | Le déplacement dans une vidéo au scroll saccade sans image clé à chaque image, est imprécis sur iOS et exige des requêtes `Range` que le serveur PHP de développement ne gère pas. Les images se chargent du grossier au fin : le film est parcourable avant la fin du téléchargement | Appliqué (22/11/2026) |
| 018 | La maquette Google Stitch est **traduite** dans notre code, pas copiée | Elle reposait sur Tailwind par CDN, Google Fonts, une police d'icônes et des images hébergées chez Google : ressources externes, poids et droits incertains. Sa palette et ses composants (DESIGN.md) sont repris dans nos jetons CSS | Appliqué (22/11/2026) |
| 019 | Icônes : Symfony UX Icons avec le seul jeu **MDI** (Material Design Icons, Apache 2.0), fichiers SVG locaux | Un seul style visuel, proche de la maquette ; MDI couvre les 9 types de carrosserie de `BodyType` ; aucun appel externe à l'exécution | Appliqué (22/11/2026) |
| 020 | **Données d'exemple** pour « Annonces à la une » (`App\Demo\HomepageDemo`), signalées sur la page | Choix du porteur du projet : voir le design complet avant le catalogue | **Supprimé le 22/11/2026** : l'accueil lit les annonces publiées dans la base |
| 021 | Convention **`data-soon`** pour tout bouton ou formulaire dont la fonction n'existe pas encore : il affiche « Bientôt disponible » au lieu de mener à une page inexistante | Rien ne fait semblant de fonctionner. Un test fonctionnel interdit les liens morts et les liens `data-soon` | Appliqué ; retirer l'attribut à chaque phase livrée |
| 022 | Police unique : Archivo variable (pas de Space Grotesk) | Les axes largeur et graisse couvrent les titres étirés et le texte étroit décrits par DESIGN.md, avec un seul fichier de 90 Ko | Appliqué (22/11/2026) |
| 023 | **Style de code hybride** : le modèle (entités, énumérations, validation, tests) reste complet ; les fonctionnalités à venir suivent le style du cours (contrôleur + dépôt + classe `FormType` + gabarit Twig qui étend `base`) ; un service n'est ajouté que si une règle sert à plusieurs endroits | Choix du porteur du projet le 22/11/2026, après lecture d'un projet de cours (3 entités, contrôleurs qui font tout). Garde le niveau demandé par le cahier des charges tout en restant lisible par toute l'équipe. Guide : `GUIDE_DE_LECTURE.md` | Appliqué |
| 024 | **Simplification du code PHP** (22/11/2026, après « utiliser les bases ») : suppression des traits `CreatedAtTrait` et `TimestampableTrait` (chaque entité déclare son `createdAt`, et `updatedAt` pour les trois entités qui en ont besoin), de `TranslatableEnumTrait` (chaque énumération écrit sa méthode `trans()`), des classes `VehicleYear` et `SingleMainImage` avec leurs validateurs (remplacées par deux méthodes `#[Assert\Callback]` dans `CarListing`) et du paquet `symfony/clock`. **Conservé**, car le cahier des charges l'exige ou parce que c'est de la sécurité : les 8 énumérations, l'historique de modération, la règle « une image principale », l'interdiction de s'écrire à soi-même, les 3 exceptions métier, `User::__serialize` (le hash du mot de passe ne va pas dans la session), le filtre `grouped`, l'aide `Slug` | Les entités gardent le même comportement et le même schéma SQL : 9 colonnes `created_at`, 3 `updated_at`, identiques. Les tests des deux anciens validateurs ont été repris dans `CarListingValidationTest` | Appliqué |
| 025 | **Comptes** : `form_login` avec jeton CSRF, déconnexion sur `/deconnexion`, cookie « rester connecté » lié au mot de passe (il cesse de marcher si le mot de passe change), `UserChecker` qui refuse un compte désactivé, inscription par un formulaire (`RegistrationType`) qui remplit `RegistrationData` puis crée l'entité `User` avec un mot de passe haché, connexion automatique après inscription. Les propriétés de `RegistrationData` acceptent `null` : c'est la validation qui refuse le vide | Un champ obligatoire laissé vide ne doit pas produire une page d'erreur 500. Le jeton CSRF « sans état » de Symfony 7.4 vérifie l'en-tête `Origin` de la requête : les tests HTTP l'envoient explicitement | Appliqué |
| 026 | **Catalogue** : les filtres sont des paramètres de l'adresse (`/annonces?body=suv&sort=price_desc`), lus de façon tolérante (une valeur invalide est ignorée, jamais une erreur 400) ; requêtes dans `CarListingRepository` avec jointures chargeant modèle, marque et photos en une seule requête (`Paginator`) ; 9 annonces par page ; une annonce a une seule adresse `/annonces/{id}-{titre}` (un titre périmé est redirigé en 301) ; le compteur de vues est une mise à jour SQL directe pour ne pas modifier la date « modifiée le » ; seules les annonces publiées sont visibles, les autres répondent 404 | Adresses partageables et indexables, pas de doublon de contenu, aucune fuite de brouillon | Appliqué |
| 027 | Les photos des annonces vivent dans `public/uploads/listings/` (ignoré par git). Les données de développement y copient six photos de démonstration ; l'envoi réel arrive en Phase 4 | Même emplacement pour les données de démonstration et pour les vraies photos, donc rien à changer dans les pages | Appliqué |

| 028 | **Pages dessinées avant leurs données** (« pages maquettes », 22/11/2026) : 15 pages (et un formulaire de signalement sur la fiche d'annonce) construites avec leur mise en page complète, leurs états vides et leurs règles d'accès (`access_control`, `#[IsGranted]`), mais alimentées par `App\Demo\SampleData` (une seule classe, des tableaux). Chaque page qui l'utilise affiche l'avis « informations d'exemple » (`_sample_notice.html.twig`) ; ses formulaires portent `data-soon` ; les clés d'un véhicule d'exemple portent les noms des propriétés de `CarListing`. Les noms, téléphones et adresses d'exemple sont inventés et visiblement faux (`.test`, `+216 00 …`) | Choix du porteur du projet : valider le design et l'organisation avant de brancher les données. Brancher une page = remplacer l'appel à `SampleData` par un appel à un dépôt, retirer `data-soon` et l'avis, puis supprimer la méthode d'exemple : `grep -r SampleData src templates tests` donne la liste restante. Les accès par rôle sont déjà réels et testés (`DesignPagesTest`) | **Appliqué le 22/11/2026, puis soldé le 23/11/2026** : toutes ces pages lisent la base, `SampleData` et ses deux gabarits sont supprimés (`ROADMAP.md` §3 quater et septies) |
| 029 | Le menu complet de l'en-tête (liens, « Mon compte », « Se déconnecter », bouton Publier) apparaît à partir de **1180 px** et non 1024 px | À 1024 px, un membre connecté dépassait la largeur de l'écran (page qui défilait de côté). Dessous, le menu burger de l'en-tête reprend les mêmes liens | Appliqué |

| 030 | **Publication d'une annonce** : un objet de saisie `ListingData` et un `ListingType` (ADR-015 appliquée) ; les photos passent par `ListingPhotoStorage` qui les **décode, redresse, réduit à 1600 px et réécrit en WebP** sous un nom aléatoire ; limites provisoires de **10 photos de 5 Mo** (16 millions de pixels) ; l'orientation EXIF est lue par une petite fonction maison car l'extension `exif` est absente ; les photos vont dans `public/uploads/listings/` (paramètre `app.listing_photos_dir`, autre dossier `var/test-uploads/` en test) | Une photo envoyée n'est jamais conservée telle quelle : la réécrire supprime les métadonnées (position GPS) et tout code caché dans le fichier ; le nom est choisi par le serveur ; WebP garde un site léger. Si l'écriture en base échoue, les fichiers déjà écrits sont supprimés | Appliqué (23/11/2026) |
| 031 | **Actions sur une annonce** (envoyer, marquer vendue, supprimer un brouillon) : routes en POST seulement, jeton CSRF (`csrf_token('submit')`), `ListingVoter` (`LISTING_MANAGE` : le propriétaire, personne d'autre, pas même un administrateur), transitions imposées par `CarListing::changeStatus`. Seul un brouillon est supprimable : une annonce envoyée garde son historique pour les modérateurs. Les messages « annonce envoyée... » sont des messages flash, lus seulement pour un membre connecté (les lire démarre la session) | Un identifiant dans une adresse n'autorise rien à lui seul ; le bouton masqué ne suffit pas, le serveur re-vérifie | Appliqué (23/11/2026) |
| 032 | Tant que **modifier une annonce** n'existe pas, un brouillon doit contenir au moins une photo | Un brouillon sans photo ne pourrait jamais être complété. La règle sera assouplie avec la modification | **Remplacé par ADR-041** (23/11/2026) |

| 033 | **Administration** : une seule classe `AdminController` (pages et actions), accès par `access_control` (`ROLE_MODERATOR`, et `ROLE_ADMIN` pour les comptes), actions en POST avec jeton CSRF. Tout changement d'état d'une annonce passe par `CarListing::changeStatus` (historique), tout changement d'état d'un signalement par `Report::changeStatus` (transitions de `ReportStatus`, qui et quand). La file de modération est triée par la date d'envoi (dernière étape vers « en attente »), pas par la date de création, et triée en PHP : la file est courte | Un modérateur ne peut ni sauter une étape ni publier ce qui n'a pas été envoyé ; un refus exige un message que le vendeur voit. Le brouillon resté longtemps chez son auteur ne passe pas devant les annonces envoyées avant lui | Appliqué (23/11/2026) |
| 034 | **Compte désactivé = déconnecté tout de suite** : `User` implémente `EquatableInterface` (`isEqualTo` refuse un compte inactif, et un mot de passe changé comme Symfony le fait par défaut, mais pas un e-mail changé). Les annonces d'un compte désactivé sont masquées du catalogue (`publishedQuery` exige `o.isActive = true`) sans être modifiées : elles reviennent à la réactivation | Sans cela, un membre désactivé par un administrateur restait connecté jusqu'à la fin de sa session, et ses annonces restaient visibles | Appliqué (23/11/2026) |
| 035 | **Limitation des tentatives de connexion** : `login_throttling` de Symfony, 5 essais par 15 minutes par couple adresse + ordinateur. En test, les compteurs sont dans un service en mémoire (`test.login_throttling_cache`, `services.yaml`) qui n'est **pas** remis à zéro entre deux requêtes d'un même test (un « pool » du framework l'est, ce qui rendait la limite impossible à tester) | Les connexions ratées des autres tests ne se cumulent pas d'un test à l'autre : chaque test part de zéro | Appliqué (23/11/2026) |
| 036 | **Signalement réservé aux membres connectés** : un signalement a un auteur à qui poser des questions, et des signalements anonymes seraient un moyen facile de harceler un vendeur. Refusés : sa propre annonce, un second signalement non clos sur la même annonce, une annonce non publiée | Garde le travail des modérateurs lisible | Appliqué (23/11/2026) |
| 037 | **Mot de passe oublié et vérification d'e-mail reportés** : ils demandent d'envoyer des e-mails et aucun service d'envoi n'est configuré (`symfony/mailer` n'est pas installé). La page `/mot-de-passe-oublie` reste une maquette (`data-soon`) | Ne pas simuler une fonction qui ne peut pas marcher. Décision ouverte, ROADMAP §4 | **Reporté, puis confirmé par le porteur du projet le 23/11/2026** (« non pas besoin de mail et vérification, garder le simple pour le moment ») : le code d'envoi qui avait été commencé a été retiré en entier (pas de `symfony/mailer`, pas de jeton de réinitialisation) |
| 038 | **Favoris et comparateur** : les favoris sont en base (`Favorite`, unique par membre + annonce, bascule en POST), le comparateur est **en session** (`CompareList`, 3 annonces, ne démarre pas de session pour un visiteur qui n'a rien ajouté). Les cartes lisent leurs états par des fonctions Twig (`ListsExtension` : `favorite_ids()`, `compare_ids()`, `unread_messages()`), calculées **une fois par requête** (`ResetInterface` pour que les tests et les processus longs ne gardent rien). Après une action, la redirection revient à la page d'où l'on vient (`LocalRedirect::backPath` : en-tête `Referer` accepté seulement s'il désigne **le même site**, sinon page par défaut) | Un favori engage un compte, un comparateur non : pas de table pour un choix de quelques minutes. La redirection de retour ne doit pas devenir une redirection ouverte vers un autre site | Appliqué (23/11/2026) |
| 039 | **Concessionnaires** : un membre crée lui-même son `DealerProfile` (`/compte/pro/creer`), l'adresse publique (`slug`) est générée et unique (`DealerProfileRepository::uniqueSlugFor`), et la session est **rafraîchie par `Security::login`** juste après, car `ROLE_DEALER` est dérivé du profil (ADR-007) et le jeton de session porte les anciens rôles. Le badge « vérifié » est posé par un administrateur (`verifiedAt`), jamais par le membre. L'annuaire ne montre que les profils de comptes **actifs** | Une seule source de vérité pour le rôle ; un compte désactivé disparaît aussi de l'annuaire | Appliqué (23/11/2026) |
| 040 | **Messagerie** : une conversation par couple (annonce, acheteur), retrouvée plutôt que dupliquée ; `ConversationVoter` (participants seulement, **administrateur compris** : lire des échanges privés n'est pas un pouvoir de modération) ; on ne s'écrit pas à soi-même ; « non lu » calculé à partir de `buyerLastReadAt` / `sellerLastReadAt` et de `lastMessageAt`, sans table de plus. La pastille du menu est comptée en une requête | Les messages sont des données privées : le rôle ne suffit pas, il faut être partie à l'échange | Appliqué (23/11/2026) |
| 041 | **Modifier une annonce** : dans les statuts brouillon, en attente, refusée, publiée ; une annonce **publiée** qui est modifiée repasse **en attente** (ce que les modérateurs ont approuvé n'est plus ce qui est écrit) ; un brouillon peut n'avoir **aucune photo** (remplace ADR-032), mais l'envoi pour vérification et toute annonce sortie du brouillon en exigent une ; 10 photos au plus au total. Le groupe de validation `photos_required` n'est utilisé que pour une **nouvelle** annonce envoyée ; pour une annonce existante, le contrôleur additionne les photos déjà là, retirées et ajoutées (la validation d'un formulaire ne connaît pas les photos en base). Les fichiers retirés sont effacés **après** l'écriture en base, les nouveaux fichiers sont effacés si l'écriture échoue | Une annonce ne perd jamais ses photos par erreur, et ne reste jamais visible avec un contenu que personne n'a relu | Appliqué (23/11/2026) |
| 042 | **Administration étendue** : liste de toutes les annonces (`/admin/annonces`), marques et modèles (`AdminCatalogueController`, administrateur seulement : on **désactive**, on ne supprime pas, les clés étrangères sont en `RESTRICT`), badge de concessionnaire vérifié. Le champ caché `back` d'une action n'accepte que deux noms de route (`admin_listings`, `admin_reports`) : jamais une adresse fournie par le client | Même mécanisme que ADR-033 (POST, CSRF, `changeStatus`) ; pas de redirection ouverte | Appliqué (23/11/2026) |
| 043 | **Note de traitement d'un signalement** : un champ facultatif de 1 000 caractères au plus, envoyé avec « Traiter » ou « Rejeter » ; il est gardé dans `Report.resolutionNote`. Les boutons « Traiter » et « Rejeter » partagent un seul formulaire (le second utilise `formaction`) | Une décision de modération se justifie ; le motif n'est pas visible du signaleur ni du vendeur, seulement de l'équipe | Appliqué (23/11/2026) |
| 044 | **Changement de rôle** : réservé à l'administrateur ; seuls trois choix existent (membre, modérateur, administrateur), jamais `ROLE_DEALER` (dérivé, ADR-007) ni une chaîne libre ; on ne change pas **son propre** rôle ; un seul rôle stocké, le plus haut. `User::isEqualTo` compare les rôles stockés : le compte modifié est **déconnecté tout de suite** (complète ADR-034) | Sans cette comparaison, Symfony garderait les anciens rôles dans la session jusqu'à sa fin : un modérateur rétrogradé garderait ses droits. L'interdiction de changer son propre rôle garantit qu'il reste toujours un administrateur | Appliqué (23/11/2026) |
| 045 | **Logos de concessionnaires** : la classe `ListingPhotoStorage` est réutilisée telle quelle, avec **une seconde instance** déclarée dans `config/services.yaml` (`app.dealer_logo_storage` : dossier `public/uploads/logos`, 400 px au plus). Pas de nouvelle classe. La transparence est conservée (`imagesavealpha`). L'ancien fichier est effacé après l'écriture en base, le nouveau si elle échoue | Mêmes garanties que pour les photos (décodage, ré-encodage, nom aléatoire) sans second code à maintenir | Appliqué (23/11/2026) |
| 046 | **Référencement de base** : `robots.txt` et `sitemap.xml` sont des routes (`SeoController`) construites sur les vraies données, jamais des fichiers à tenir à jour ; l'adresse canonique est produite par `base.html.twig` à partir de la **route** et de ses paramètres (donc sans les filtres de l'adresse), et omise quand il n'y a pas de route ; balises Open Graph depuis les blocs `title` et `description` (déjà échappés : pas de double échappement) ; la fiche d'annonce ajoute `og:image` | Une annonce non publique ne doit jamais apparaître dans un plan du site ; un plan écrit à la main se périmerait | Appliqué (23/11/2026) |
| 047 | **Couleur choisie dans une liste** : 14 couleurs dans `ReferenceCatalogue::COLORS` (nom => teinte), un `ChoiceType` étendu (boutons radio) dessiné en pastilles par le gabarit ; la valeur stockée reste le nom français (colonne texte inchangée, pas de migration). Une couleur déjà écrite hors liste est ajoutée aux choix de **cette** annonce pour ne pas être perdue à la modification ; une valeur envoyée hors liste est refusée | Un mot libre donnait « rouge », « Rouge », « rouge vif » : impossible à filtrer plus tard. Garder le nom évite de convertir les annonces existantes | Appliqué (23/11/2026) |
| 048 | **L'espace admin se voit dans l'en-tête** : bouton « Administration » pour `ROLE_MODERATOR` (donc aussi les administrateurs, par la hiérarchie). La classe `site-header--staff` décale l'apparition du menu complet de 1180 à 1320 px | Un lien caché dans le compte ne se trouve pas. La largeur du menu dépend du rôle, pas de l'écran seul | Appliqué (23/11/2026) |
| 049 | **Accessibilité mesurée, pas supposée** : deux rouges, `--av-red` (fonds, bordures, icônes) et `--av-red-text` (texte, 5,4:1 sur le fond) ; texte de 12 px au minimum ; cibles tactiles de 44 px (agrandies par un pseudo-élément quand le dessin doit rester petit) ; la carte de titre de l'accueil montre le titre et la recherche **avant** que le film ne bouge (le film les écarte puis les rend). Audit complet : `docs/AUDIT_DESIGN.md` | Un rouge à 3,8:1 est illisible en petit ; un premier écran vide ne dit pas ce qu'est le site ; un doigt ne vise pas 16 px | Appliqué (24/11/2026) |
| 050 | **Catalogue allégé** : les cinq filtres secondaires sont dans un `<details>` (ouvert quand l'un d'eux est actif, avec le décompte dans son titre) ; la carte d'annonce garde seulement le cœur et le comparateur sur la photo, le type de vendeur sur la ligne du lieu, et des spécifications à icônes plutôt que des puces. Échelle de rayons : jetons `--av-radius-field` (8), `--av-radius-card` (12), `--av-radius-panel` (16) et la pilule (999) | Les filtres rares ne doivent pas cacher les annonces sur un téléphone ; une pastille posée sur une photo gêne la photo ; une seule échelle de rayons évite les écarts d'une page à l'autre | Appliqué (24/11/2026) |

## 8. Limites connues du poste de développement

- `upload_max_filesize=2M`, `post_max_size=8M`, `memory_limit=128M` dans `C:\php\php.ini` : **trop bas** pour envoyer plusieurs photos. Le serveur de développement du projet les relève lui-même (`-d upload_max_filesize=12M -d post_max_size=64M -d memory_limit=256M`, voir `.claude/launch.json`) sans toucher à `php.ini`. **En production**, régler au moins ces valeurs (12M / 64M / 256M).
- MySQL 8.0.44 : le service Windows `MySQL80` est enregistré mais les binaires étaient absents lors de l'audit ; il doit être réparé ou réinstallé pour exécuter les migrations et les tests d'intégration (`docs/DEVELOPMENT_GUIDELINES.md` §2).
