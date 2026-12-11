# AUTOVISION : modélisation UML

Cette version présente les fonctions simples du site : consulter les voitures, passer une commande et gérer le catalogue.

## 1. Cas d'utilisation

```mermaid
flowchart LR
    V([Visiteur])
    M([Membre])
    A([Administrateur])

    subgraph Site
        U1(Voir le catalogue)
        U2(Voir une voiture)
        U3(S'inscrire et se connecter)
    end

    subgraph Compte
        M1(Commander une voiture)
        M2(Voir ses commandes)
        M3(Modifier son profil)
    end

    subgraph Administration
        A1(Ajouter et modifier une voiture)
        A2(Accepter ou annuler une commande)
        A3(Activer ou désactiver un membre)
        A4(Gérer les marques et modèles)
    end

    V --- U1 & U2 & U3
    M --- U1 & U2 & M1 & M2 & M3
    A --- A1 & A2 & A3 & A4
    M -. hérite de .-> V
```

Une commande est une demande enregistrée dans le site. Il n'y a pas de paiement en ligne. Après acceptation, le membre voit le numéro de contact de la voiture.

## 2. Diagramme de classes

```mermaid
classDiagram
    class User {
        +int id
        +string email
        +string[] roles
        +string password
        +bool active
    }
    class Brand {
        +string name
        +string slug
    }
    class CarModel {
        +string name
        +string slug
    }
    class CarListing {
        +string title
        +string description
        +int price
        +int year
        +int mileage
        +string status
    }
    class ListingImage {
        +string filename
    }
    class CarOrder {
        +string status
        +DateTime createdAt
    }

    Brand "1" --> "*" CarModel : contient
    CarModel "1" --> "*" CarListing : modèle
    CarListing "1" *-- "*" ListingImage : photos
    User "1" --> "*" CarOrder : commande
    CarListing "1" --> "*" CarOrder : voiture commandée
```

## 3. Parcours d'une commande

```mermaid
sequenceDiagram
    actor Membre
    participant O as OrderController
    participant DB as Base de données
    actor Admin as Administrateur

    Membre->>O: Commander une voiture
    O->>DB: Enregistrer la commande (pending)
    O-->>Membre: Afficher Mes commandes
    Admin->>DB: Accepter ou annuler la commande
    Note over DB: Si acceptée, la voiture devient vendue
    Membre->>DB: Consulter la commande
    DB-->>Membre: Afficher le statut et le contact si acceptée
```
