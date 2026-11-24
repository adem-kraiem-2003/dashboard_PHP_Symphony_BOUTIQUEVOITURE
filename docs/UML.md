# AUTOVISION — Modélisation UML

Les diagrammes sont en [Mermaid](https://mermaid.js.org/) : ils s'affichent dans GitHub, GitLab et la plupart des éditeurs Markdown.

## 1. Diagramme de classes (domaine)

```mermaid
classDiagram
    direction LR

    class User {
        +int id
        +string email
        +string[] roles
        +string password
        +string firstName
        +string lastName
        +string phone
        +bool isVerified
        +bool isActive
        +getRoles() string[]
        +isDealer() bool
        +isSameAs(User) bool
    }
    class DealerProfile {
        +string companyName
        +string slug
        +string phone
        +string city
        +DateTimeImmutable verifiedAt
    }
    class Brand {
        +string name
        +string slug
        +bool isActive
    }
    class CarModel {
        +string name
        +string slug
        +bool isActive
        +getFullName() string
    }
    class CarListing {
        +string title
        +string slug
        +int price
        +string currency
        +int year
        +int mileage
        +ListingStatus status
        +SellerType sellerType
        +changeStatus(ListingStatus, User, string)
        +addImage(ListingImage)
        +setMainImage(ListingImage)
        +removeImage(ListingImage)
    }
    class ListingImage {
        +string filename
        +int position
        +bool isMain
    }
    class ListingModerationLog {
        +ListingStatus previousStatus
        +ListingStatus newStatus
        +string comment
        +DateTimeImmutable createdAt
    }
    class Favorite {
        +DateTimeImmutable createdAt
    }
    class Conversation {
        +DateTimeImmutable lastMessageAt
        +addMessage(User, string) Message
        +isParticipant(User) bool
        +markReadBy(User)
    }
    class Message {
        +string content
        +DateTimeImmutable createdAt
    }
    class Report {
        +ReportReason reason
        +ReportStatus status
        +string details
        +string resolutionNote
    }

    class SellerType { <<enumeration>> PRIVATE DEALER }
    class ListingStatus { <<enumeration>> DRAFT PENDING PUBLISHED REJECTED SOLD SUSPENDED EXPIRED }
    class FuelType { <<enumeration>> PETROL DIESEL HYBRID PLUG_IN_HYBRID ELECTRIC LPG }
    class Transmission { <<enumeration>> MANUAL AUTOMATIC }
    class BodyType { <<enumeration>> SEDAN HATCHBACK SUV COUPE CONVERTIBLE STATION_WAGON MINIVAN PICKUP VAN }
    class VehicleCondition { <<enumeration>> NEW USED }
    class ReportReason { <<enumeration>> FRAUD MISLEADING_INFORMATION DUPLICATE INAPPROPRIATE_CONTENT ALREADY_SOLD OTHER }
    class ReportStatus { <<enumeration>> OPEN IN_REVIEW RESOLVED DISMISSED }

    User "1" o-- "0..1" DealerProfile : profil optionnel
    User "1" --> "0..*" CarListing : possède
    Brand "1" --> "1..*" CarModel : regroupe
    CarModel "1" --> "0..*" CarListing : décrit
    CarListing "1" *-- "0..*" ListingImage : images
    CarListing "1" *-- "0..*" ListingModerationLog : historique
    ListingModerationLog "0..*" --> "0..1" User : acteur
    User "1" --> "0..*" Favorite
    CarListing "1" --> "0..*" Favorite
    CarListing "0..1" <-- "0..*" Conversation : à propos de
    User "1" <-- "0..*" Conversation : acheteur
    User "1" <-- "0..*" Conversation : vendeur
    Conversation "1" *-- "0..*" Message
    Message "0..*" --> "1" User : expéditeur
    CarListing "1" --> "0..*" Report
    Report "0..*" --> "0..1" User : signalé par
    Report "0..*" --> "0..1" User : traité par

    CarListing ..> ListingStatus
    CarListing ..> SellerType
    CarListing ..> FuelType
    CarListing ..> Transmission
    CarListing ..> BodyType
    CarListing ..> VehicleCondition
    Report ..> ReportReason
    Report ..> ReportStatus
```

## 2. Cycle de vie d'une annonce

```mermaid
stateDiagram-v2
    [*] --> DRAFT : création
    DRAFT --> PENDING : soumission (propriétaire)
    PENDING --> PUBLISHED : validation (modérateur)
    PENDING --> REJECTED : refus avec motif
    PENDING --> DRAFT : retrait par le propriétaire
    REJECTED --> PENDING : nouvelle soumission
    REJECTED --> DRAFT : reprise en brouillon
    PUBLISHED --> SOLD : marquée vendue
    PUBLISHED --> SUSPENDED : suspension (modérateur)
    PUBLISHED --> EXPIRED : date d'expiration
    PUBLISHED --> PENDING : modification majeure, nouvelle modération
    SUSPENDED --> PUBLISHED : réactivation (modérateur)
    EXPIRED --> PENDING : renouvellement
    SOLD --> [*]
```

`PUBLISHED` n'est atteignable que depuis `PENDING` ou `SUSPENDED`. `SOLD` est final. Chaque transition valide ajoute une ligne à `ListingModerationLog` ; une transition interdite lève `InvalidListingStatusTransitionException` et ne modifie rien. La matrice complète est testée dans `ListingStatusTest`.

## 3. Séquence : publication d'une annonce (Phases 4 et 5)

```mermaid
sequenceDiagram
    actor V as Vendeur
    actor M as Modérateur
    participant C as Contrôleur
    participant LS as ListingService
    participant MS as ListingModerationService
    participant L as CarListing
    participant DB as MySQL

    V->>C: Soumet le formulaire (images + données)
    C->>LS: submit(listing, vendeur)
    Note over LS: contrôle ListingVoter, validation, ImageUploadService
    LS->>L: changeStatus(PENDING, vendeur)
    L-->>LS: ListingModerationLog ajouté
    LS->>DB: flush
    M->>C: Ouvre la file de modération
    M->>C: Valide l'annonce
    C->>MS: approve(listing, modérateur, commentaire)
    MS->>L: changeStatus(PUBLISHED, modérateur, commentaire)
    L-->>MS: publishedAt posé, journal ajouté
    MS->>DB: flush
    MS-->>V: notification (phase ultérieure)
```

## 4. Séquence : messagerie privée (Phase 7)

```mermaid
sequenceDiagram
    actor A as Acheteur
    participant C as Contrôleur
    participant V as ConversationVoter
    participant MS as MessagingService
    participant Cv as Conversation
    participant DB as MySQL

    A->>C: Écrit au vendeur depuis la fiche annonce
    C->>MS: startOrGet(listing, acheteur)
    alt l'acheteur est le propriétaire de l'annonce
        MS-->>C: SelfMessagingNotAllowedException
    else
        MS->>Cv: new Conversation(listing, acheteur)
        MS->>Cv: addMessage(acheteur, texte)
        MS->>DB: flush
    end
    A->>C: Ouvre /messages/{id}
    C->>V: isGranted(VIEW, conversation)
    V->>Cv: isParticipant(utilisateur)
    alt non participant
        V-->>C: refusé (403)
    else
        V-->>C: accordé
    end
```

## 5. Cas d'utilisation

```mermaid
flowchart LR
    Visiteur([Visiteur])
    Utilisateur([Utilisateur connecté])
    Concession([Concessionnaire])
    Moderateur([Modérateur])
    Admin([Administrateur])

    subgraph Catalogue
        UC1[Consulter la homepage]
        UC2[Rechercher et filtrer]
        UC3[Voir une annonce]
        UC4[Comparer 3 véhicules max]
    end
    subgraph Compte
        UC5[S'inscrire / se connecter]
        UC6[Gérer son profil]
    end
    subgraph Interactions
        UC7[Ajouter aux favoris]
        UC8[Contacter par téléphone]
        UC9[Envoyer un message]
        UC10[Signaler une annonce]
    end
    subgraph Vente
        UC11[Créer / modifier une annonce]
        UC12[Suivre le statut]
        UC13[Marquer comme vendue]
        UC14[Gérer le profil concessionnaire]
        UC15[Tableau de bord concessionnaire]
    end
    subgraph Moderation
        UC16[Modérer les annonces]
        UC17[Traiter les signalements]
    end
    subgraph Administration
        UC18[Gérer utilisateurs et concessionnaires]
        UC19[Gérer marques et modèles]
        UC20[Consulter les statistiques]
    end

    Visiteur --> UC1 & UC2 & UC3 & UC4 & UC5 & UC8
    Utilisateur --> UC6 & UC7 & UC9 & UC10 & UC11 & UC12 & UC13
    Concession --> UC14 & UC15 & UC11
    Moderateur --> UC16 & UC17
    Admin --> UC18 & UC19 & UC20 & UC16 & UC17
```

Les acteurs plus spécialisés héritent des capacités des précédents : un utilisateur connecté fait tout ce que fait un visiteur, un concessionnaire est un utilisateur, un administrateur inclut le modérateur.

## 6. Modèle entité-relation

```mermaid
erDiagram
    app_user ||--o| dealer_profile : "owner_id (unique)"
    app_user ||--o{ car_listing : "owner_id"
    brand ||--|{ car_model : "brand_id"
    car_model ||--o{ car_listing : "car_model_id"
    car_listing ||--o{ listing_image : "listing_id"
    car_listing ||--o{ listing_moderation_log : "listing_id"
    app_user |o--o{ listing_moderation_log : "actor_id"
    app_user ||--o{ favorite : "user_id"
    car_listing ||--o{ favorite : "listing_id"
    car_listing |o--o{ conversation : "listing_id"
    app_user ||--o{ conversation : "buyer_id"
    app_user ||--o{ conversation : "seller_id"
    conversation ||--o{ message : "conversation_id"
    app_user ||--o{ message : "sender_id"
    car_listing ||--o{ report : "listing_id"
    app_user |o--o{ report : "reporter_id / handled_by_id"
```

Détail des colonnes et des comportements de suppression : `DATABASE.md`.
