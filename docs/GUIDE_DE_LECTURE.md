# AUTOVISION : guide de lecture du code

Ce guide est fait pour quelqu'un qui connaît les bases de Symfony vues en cours (routes, contrôleurs, entités, relations Doctrine, Twig, formulaires) et qui veut retrouver ces notions dans AUTOVISION pour les comprendre, les présenter et les modifier.

> Décision du 22/11/2026 : **style hybride**. Le modèle de données, la validation et les tests restent complets. Les prochaines fonctionnalités (annonces, comptes, messages) sont écrites dans le style du cours : un contrôleur, un dépôt, un formulaire, un gabarit Twig qui hérite de `base.html.twig`. On ajoute un service seulement quand une règle l'exige.

## 1. Le trajet d'une page

Rien de nouveau par rapport au cours :

```
Navigateur  →  Route (#[Route])  →  Contrôleur  →  render(gabarit Twig)  →  page HTML
                                        │
                                        └→ lit ou écrit en base (Entity + Repository)
```

Exemple réel : la page d'accueil.

1. `src/Controller/HomeController.php` déclare `#[Route('/', name: 'app_home')]`.
2. Sa méthode `index()` prépare les données (marques, types de carrosserie, annonces d'exemple) puis appelle `$this->render('home/index.html.twig', [...])`.
3. `templates/home/index.html.twig` **étend** `base.html.twig` (comme `{% extends 'base.html.twig' %}` dans le projet de cours) et remplit le bloc `main`.
4. Chaque section de la page est un petit fichier `templates/home/_*.html.twig` inclus avec `{{ include(...) }}`.

## 2. La carte des dossiers

| Dossier | Contenu | Équivalent dans le cours |
|---|---|---|
| `src/Controller/` | Les contrôleurs (une classe par thème) | `src/Controller/` |
| `src/Entity/` | Les tables : `User`, `CarListing`, `Brand`... | `src/Entity/` (Job, Candidature, Image) |
| `src/Repository/` | Les requêtes sur une entité (`findBy`, requêtes maison) | `src/Repository/` |
| `src/Enum/` | Listes de valeurs fixes : statut d'une annonce, carburant... | Nouveau : le cours utilise des chaînes libres |
| `src/Exception/` | Erreurs métier (ex. « un vendeur ne peut pas s'écrire à lui-même ») | Nouveau |
| `src/Service/` | Classes utilitaires appelées par les contrôleurs (`HeroMedia`) | Nouveau : le cours met tout dans le contrôleur |
| `src/DataFixtures/` | Jeu de données de départ pour développer | Nouveau |
| `templates/` | Pages Twig : `base.html.twig`, `home/`, `partials/` | `templates/` |
| `translations/` | Tous les textes affichés, en français | Nouveau : le cours écrit les textes dans Twig |
| `assets/` | CSS, JavaScript, police, icônes | `public/css/app.css` |
| `config/` | Réglages Symfony | `config/` |
| `migrations/` | Historique des changements de la base | `src/Migrations/` |
| `tests/` | Tests automatiques | Absent du cours |
| `docs/` | Documentation du projet | Absente du cours |

## 3. Les notions du cours, une par une

### Entité et relation

Comme `Job` et `Candidature` dans le cours, avec les mêmes attributs `#[ORM\...]`. Exemple : une annonce appartient à un utilisateur (`ManyToOne`, comme une candidature appartient à un job).

```php
// src/Entity/CarListing.php
#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
private User $owner;
```

Différences avec le cours, et pourquoi :

- **Pas de `?int = null` partout** : une annonce est créée avec ses données obligatoires (`new CarListing($owner, $carModel, ...)`), donc on ne peut pas avoir une annonce vide.
- **Les noms de propriétés sont toujours en `camelCase`** (`fiscalHorsePower`, jamais `$expires_At`). Doctrine fabrique le nom de colonne SQL (`fiscal_horse_power`).
- **Les règles du métier sont dans l'entité** : `CarListing::changeStatus()` refuse un passage interdit (par exemple publier un brouillon sans modération).

### Enum (liste de valeurs fixes)

Au lieu d'une chaîne libre comme `'Data analyste'`, on choisit dans une liste fermée :

```php
// src/Enum/FuelType.php
enum FuelType: string { case PETROL = 'petrol'; case DIESEL = 'diesel'; /* ... */ }
```

Les libellés français (« Essence », « Diesel ») sont dans `translations/enums.fr.yaml`. En Twig : `{{ listing.fuel|trans }}`.

### Validation

Les contraintes `#[Assert\...]` de Symfony vérifient les données avant l'enregistrement : le prix doit être positif, le kilométrage ne peut pas être négatif.

```php
#[Assert\Positive(message: 'listing.price_positive')]
private int $price;
```

### Héritage Twig

Identique au cours : `base.html.twig` définit des blocs, les pages les remplissent.

| Dans le cours | Dans AUTOVISION |
|---|---|
| `{% block title %}` | `{% block title %}` |
| `{% block body %}` | `{% block main %}` |
| `{{ parent() }}` | `{{ parent() }}` (disponible, peu utilisé) |
| `<link>` vers `{{ asset('css/app.css') }}` | `import './styles/app.css'` dans `assets/app.js` : AssetMapper ajoute la balise tout seul via `{{ importmap('app') }}` |

### Formulaire

Le premier vrai formulaire est l'**inscription** : `src/Form/RegistrationType.php` décrit les champs (comme le `createFormBuilder` du cours, mais dans une classe à part), `src/Form/RegistrationData.php` reçoit les valeurs, et `src/Controller/RegistrationController.php` fait `handleRequest`, `isValid`, `persist`, `flush` puis redirige. À lire en premier pour comprendre le style des prochains formulaires. L'apparence de tous les formulaires est définie une seule fois dans `templates/form/theme.html.twig`.

Les pages de **connexion** et de **déconnexion** sont gérées par Symfony Security (`config/packages/security.yaml`) : le contrôleur `SecurityController` ne fait qu'afficher la page.

### Migration

Comme le cours : `php bin/console make:migration` puis `doctrine:migrations:migrate`. La première migration attend que MySQL fonctionne (voir `ROADMAP.md`).

## 4 bis. Suivre une page qui lit la base : le catalogue

1. `src/Controller/ListingController.php`, méthode `index()` : lit les filtres de l'adresse, appelle le dépôt, rend la page.
2. `src/Repository/CarListingRepository.php`, méthode `search()` : un `QueryBuilder` (la même notion que `findBy`, en plus complet) avec les filtres, le tri et la pagination.
3. `templates/listing/index.html.twig` : la page, qui étend `base.html.twig` ; chaque carte est `templates/partials/_listing_card.html.twig`.
4. `tests/Functional/ListingPagesTest.php` : un test crée des annonces dans la base de test, demande la page, et vérifie ce qui s'affiche.

## 4 ter. Brancher une page sur la base : l'exemple de `/favoris`

Toutes les pages du site lisent la base (il n'y a plus de données d'exemple). Celle des favoris est la plus courte à suivre :

1. `src/Controller/FavoriteController.php`, méthode `index()` : appelle `CarListingRepository::findFavoritesOf($user)` et rend la page. La méthode `toggle()` ajoute ou retire un favori (POST, jeton CSRF, puis retour à la page d'où l'on vient).
2. `src/Repository/CarListingRepository.php`, méthode `findFavoritesOf()` : un `QueryBuilder` qui ne garde que les annonces **publiées** du membre.
3. `templates/favorite/index.html.twig` : la page, qui étend `base.html.twig` ; chaque carte est `templates/partials/_listing_card.html.twig`, la même que celle du catalogue.
4. `tests/Functional/FavoritesAndCompareTest.php` : crée des membres et des annonces dans la base de test, envoie de vraies requêtes, vérifie ce qui s'affiche et ce qui est enregistré.

Les accès par rôle sont dans `config/packages/security.yaml` (`access_control` : `/admin` pour un modérateur, `/admin/utilisateurs` et `/admin/marques` pour un administrateur, `/compte`, `/favoris`, `/messages`, `/annonces/nouvelle` pour un membre) et dans les **Voters** (`ListingVoter`, `ConversationVoter`) pour tout ce qui touche à une ressource précise. Les contrôleurs `AdminController`, `SellController`, `ProfileController` et `MessageController` sont de bons exemples : ils lisent un dépôt, vérifient le jeton CSRF, demandent au Voter, et passent par les méthodes du modèle (`changeStatus`) au lieu de modifier les champs.

**Ce qui reste statique** : `/mot-de-passe-oublie` (formulaire dessiné, `data-soon`, car aucun e-mail n'est envoyé pour le moment) et `/aide` (texte).

## 4. Suivre un exemple de bout en bout : une annonce

1. **Le modèle** : `src/Entity/CarListing.php` (champs, relations, règles).
2. **Les valeurs fixes** : `src/Enum/ListingStatus.php` (brouillon, en attente, publiée...) avec la liste des passages autorisés.
3. **La validation** : attributs `#[Assert\...]` sur les champs, plus deux méthodes `#[Assert\Callback]` dans l'entité pour les règles qui demandent un peu de code (`validateYear()`, `validateImages()`).
4. **Les tests** : `tests/Unit/Entity/CarListingTest.php` vérifie les règles sans base de données.
5. **Les données de départ** : `src/DataFixtures/AppFixtures.php` crée marques, comptes et annonces.
6. **La page** (déjà faite pour l'accueil) : `HomeController` → `templates/home/index.html.twig`.

## 5. Le style de code pour la suite (modèle à suivre)

Cet exemple montre la **forme** d'un formulaire traité. Elle est appliquée pour l'inscription (`RegistrationController`) et pour la publication d'une annonce (`SellController::new`, avec `ListingType` et `ListingData`) ; l'exemple ci-dessous en est une version simplifiée.

```php
#[Route('/annonces/nouvelle', name: 'listing_new')]
public function new(Request $request, EntityManagerInterface $em): Response
{
    $form = $this->createForm(ListingType::class);   // classe FormType
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $data = $form->getData();
        $listing = new CarListing($this->getUser(), $data['carModel'], /* ... */);
        $em->persist($listing);
        $em->flush();

        return $this->redirectToRoute('listing_show', ['id' => $listing->getId()]);
    }

    return $this->render('listing/new.html.twig', ['form' => $form]);
}
```

À l'inverse du projet de cours, le formulaire est **traité** (`handleRequest`, `isValid`, `persist`, `flush`) puis la page redirige.

Règles de style pour les nouveaux fichiers :

| Sujet | Règle |
|---|---|
| Contrôleur | Une classe par thème, `#[Route]` sur chaque méthode, `EntityManagerInterface` et dépôts injectés dans la méthode |
| Services | Seulement pour une règle qui sert à plusieurs endroits (modération, messagerie, envoi d'images) |
| Formulaires | Une classe `FormType` par formulaire, dans `src/Form/` |
| Gabarits | `{% extends 'base.html.twig' %}`, un bloc `title`, un bloc `main` |
| Textes | Dans `translations/messages.fr.yaml`, jamais écrits en dur dans Twig |
| Noms | Code en anglais (comme le cahier des charges), textes à l'écran en français |
| En-tête de fichier | `declare(strict_types=1);` toujours, imports triés |
| Commentaires | Courts, pour expliquer **pourquoi**, pas ce que fait la ligne |
| Simplicité | Consigne du 22/11/2026 : **utiliser les bases**. Le code le plus simple qui marche : un fichier par page (comme `error404.html.twig`), pas de condition ni de clé de traduction assemblée dans Twig, pas d'astuce dans les tests. Si une page a trois cas, trois fichiers courts valent mieux qu'un fichier malin |

## 6. Commandes utiles

```powershell
php bin/console debug:router            # liste des routes
php bin/console lint:twig templates     # vérifie les gabarits
php bin/console doctrine:schema:validate --skip-sync   # vérifie les entités sans base
php bin/phpunit --testsuite unit        # tests sans base de données
```

## 7. Ce qu'il y a de plus que dans le cours

À savoir pour répondre à une question de l'enseignant ou d'un collègue :

- **Énumérations PHP** et **méthodes `#[Assert\Callback]`** : pour que les données soient correctes avant d'arriver en base.
- **Tests automatiques** : unitaires (sans base de données), fonctionnels (une vraie requête HTTP) et de validation (détail dans `DEVELOPMENT_GUIDELINES.md` §4).
- **AssetMapper** : charge CSS et JavaScript sans outil de build.
- **GSAP, ScrollTrigger, Three.js** : seulement sur la page d'accueil (le film qui avance avec le scroll).
- **Traductions** : tous les textes visibles sont dans un fichier, prêts pour une autre langue.

Tout le reste (relations, `render`, héritage Twig, migrations) est ce que le cours enseigne.
