# AUTOVISION : guide de lecture du code

Ce guide présente les bases Symfony utilisées dans le projet : routes, contrôleurs, entités, relations Doctrine, Twig, formulaires et migrations.

## 1. Le trajet d'une page

```text
Navigateur → Route (#[Route]) → Contrôleur → Entité / Repository → gabarit Twig
```

Exemple : une commande.
1. La fiche de la voiture affiche un formulaire POST avec un jeton CSRF.
2. `src/Controller/OrderController.php` vérifie le jeton et que la voiture est disponible.
3. Le contrôleur crée un `CarOrder` et l'enregistre avec Doctrine.
4. `templates/order/index.html.twig` affiche la commande du membre connecté.

## 2. Les dossiers

| Dossier | Contenu |
|---|---|
| `src/Controller/` | Six contrôleurs : accueil, catalogue, commandes, compte, connexion/inscription, administration |
| `src/Entity/` | `User`, `Brand`, `CarModel`, `CarListing`, `ListingImage`, `CarOrder` |
| `src/Repository/` | Requêtes de lecture pour les entités |
| `src/Catalog/` | Tableaux associatifs de marques et de choix |
| `src/Service/` | Traitement des photos et médias de l'accueil |
| `templates/` | Pages Twig et éléments partagés |
| `config/` | Réglages Symfony, dont les droits d'accès |
| `migrations/` | Historique des changements de la base |

## 3. Entités et relations

Une voiture utilise un modèle et est gérée par l'administrateur. Une commande relie un membre à une voiture :

```php
#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false)]
private User $buyer;

#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false)]
private CarListing $listing;
```

## 4. Formulaires et sécurité

Les formulaires sont construits avec le FormBuilder. Le contrôleur appelle `handleRequest()`, vérifie `isSubmitted()` et `isValid()`, puis enregistre les données avec Doctrine.

- Les pages `/admin` sont réservées au rôle `ROLE_ADMIN`.
- Les commandes et pages de compte nécessitent une connexion.
- Les boutons qui modifient une donnée envoient un jeton CSRF vérifié par le contrôleur.
- Les mots de passe sont hachés avec le service Symfony prévu à cet effet.

## 5. Parcours de bout en bout

1. L'administrateur ajoute une voiture avec `AdminController`.
2. Le visiteur la consulte dans le catalogue.
3. Le membre connecté envoie une commande avec `OrderController`.
4. L'administrateur accepte ou annule la commande.
5. Si elle est acceptée, la voiture devient vendue et le membre voit le téléphone de contact.

Pour vérifier une migration : `php bin/console doctrine:migrations:migrate`.
