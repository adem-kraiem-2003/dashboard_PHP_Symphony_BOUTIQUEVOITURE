# AUTOVISION — Cahier des charges

> Version 1.0 — 21 novembre 2026. Document vivant : toute décision importante est reportée ici ou dans `ARCHITECTURE.md` (journal des décisions).

## 1. Contexte et objectifs

AUTOVISION est une marketplace automobile destinée au **marché tunisien** : vente et achat de voitures entre particuliers et via des concessionnaires.

| Élément | Valeur |
|---|---|
| Marché initial | Tunisie |
| Devise | TND (dinar tunisien) |
| Langue principale | Français |
| Évolutivité | Architecture prête pour l'international (devise stockée par annonce, locale configurable, libellés traduisibles) |
| Identité | Dark Premium (voir §7) |

Objectifs :

1. Permettre aux **particuliers** de publier leurs voitures.
2. Permettre aux **concessionnaires** de gérer plusieurs annonces depuis un espace dédié.
3. Permettre aux **visiteurs** de rechercher, filtrer et comparer des véhicules.
4. Faciliter le **contact** entre acheteurs et vendeurs (téléphone et messagerie interne).
5. Fournir une **interface d'administration** pour modérer et piloter la plateforme.

## 2. Acteurs

| Acteur | Description | Rôle Symfony |
|---|---|---|
| Visiteur | Non connecté : consulte, recherche, compare | — (anonyme) |
| Utilisateur | Compte connecté : peut acheter **et** vendre, favoris, messagerie | `ROLE_USER` |
| Vendeur particulier | Utilisateur qui publie des annonces | `ROLE_USER` |
| Concessionnaire | Utilisateur possédant un profil concessionnaire | `ROLE_USER` + `ROLE_DEALER` (dérivé du profil, jamais stocké) |
| Modérateur | Valide ou refuse les annonces, traite les signalements | `ROLE_MODERATOR` |
| Administrateur | Gère utilisateurs, marques, modèles, statistiques | `ROLE_ADMIN` (inclut `ROLE_MODERATOR`) |

Un même compte peut être acheteur et vendeur : il n'existe pas de séparation de comptes.

## 3. Exigences fonctionnelles

La colonne **Phase** renvoie à `ROADMAP.md`.

### 3.1 Visiteurs et acheteurs

| Id | Exigence | Phase |
|---|---|---|
| V1 | Homepage immersive (hero vidéo, collection de véhicules) | 8 |
| V2 | Catalogue des véhicules publiés | 6 |
| V3 | Recherche et filtres avancés (marque, modèle, prix, année, kilométrage, carburant, boîte, carrosserie, état, ville/région, type de vendeur) | 6 |
| V4 | Tri et pagination | 6 |
| V5 | Page détaillée d'une voiture avec galerie d'images | 6 |
| V6 | Comparaison de **trois véhicules maximum** | 7 |
| V7 | Favoris (compte requis) | 7 |
| V8 | Contact téléphonique (numéro affiché sur la fiche) | 7 |
| V9 | Messagerie interne privée entre acheteur et vendeur | 7 |
| V10 | Signalement d'une annonce | 7 |

### 3.2 Vendeurs particuliers

| Id | Exigence | Phase |
|---|---|---|
| P1 | Création de compte, connexion, déconnexion, réinitialisation du mot de passe | 2 |
| P2 | Gestion du profil | 2 |
| P3 | Création et modification d'annonces | 4 |
| P4 | Upload de plusieurs images, choix de l'image principale, ordre des images | 4 |
| P5 | Suivi du statut des annonces et de l'historique de modération | 4 |
| P6 | Marquer une annonce comme vendue | 4 |

### 3.3 Concessionnaires

| Id | Exigence | Phase |
|---|---|---|
| C1 | Profil concessionnaire (société, description, adresse, téléphone, logo, matricule fiscal) | 9 |
| C2 | Présentation publique de l'entreprise | 9 |
| C3 | Gestion de plusieurs annonces | 4 / 9 |
| C4 | Tableau de bord dédié | 9 |

### 3.4 Administration

| Id | Exigence | Phase |
|---|---|---|
| A1 | Dashboard | 5 |
| A2 | Gestion des utilisateurs (activation, désactivation, rôles) | 5 |
| A3 | Gestion des concessionnaires (vérification du profil) | 5 |
| A4 | Modération des annonces (valider, refuser avec motif, suspendre) | 5 |
| A5 | Gestion des marques et des modèles | 5 |
| A6 | Gestion des signalements | 5 |
| A7 | Statistiques | 10 |

## 4. Règles métier

| Id | Règle | Où elle est garantie (Phase 1) |
|---|---|---|
| R1 | Un email unique par utilisateur (insensible à la casse) | Normalisation en minuscules dans `User::setEmail()`, index UNIQUE, `UniqueEntity` |
| R2 | Un utilisateur peut être acheteur et vendeur | Pas de type de compte ; `User` unique |
| R3 | Le profil concessionnaire est optionnel | `DealerProfile` en OneToOne optionnel ; `ROLE_DEALER` dérivé |
| R4 | Une annonce appartient à un utilisateur | `CarListing.owner` non nul |
| R5 | Une annonce doit être modérée avant publication | `ListingStatus` : `PUBLISHED` n'est atteignable que depuis `PENDING` ou `SUSPENDED` |
| R6 | Une annonce possède exactement une image principale | `CarListing::addImage/setMainImage/removeImage` + règle `CarListing::validateImages()` |
| R7 | Le prix doit être positif | Contrainte `Positive` sur `price` |
| R8 | Le kilométrage ne doit pas être négatif | Contrainte `PositiveOrZero` sur `mileage` |
| R9 | Un vendeur ne peut pas écrire à lui-même via sa propre annonce | `Conversation::__construct` lève `SelfMessagingNotAllowedException` |
| R10 | Une annonce possède un historique de modération | `ListingModerationLog`, alimenté par `CarListing::changeStatus()` |
| R11 | Les conversations restent privées entre leurs participants | `Conversation::isParticipant()` ; `ConversationVoter` en Phase 7 |
| R12 | Une annonce comparée : 3 véhicules maximum | Service de comparaison (Phase 7) |

Cycle de vie d'une annonce : `DRAFT`, `PENDING`, `PUBLISHED`, `REJECTED`, `SOLD`, `SUSPENDED`, `EXPIRED` (transitions autorisées : `UML.md`).

Règle d'interprétation de R6 : « exactement une image principale » s'applique dès qu'une annonce a des images. Un brouillon (`DRAFT`) peut ne pas avoir encore d'image ; toute annonce soumise à modération doit en avoir au moins une.

## 5. Exigences non fonctionnelles

| Domaine | Exigence |
|---|---|
| Sécurité | Mots de passe hachés (hasher Symfony `auto`), CSRF sur tous les formulaires, autorisations par Voters, validation serveur systématique, uploads contrôlés (type MIME réel, taille, renommage, ré-encodage), vérification du propriétaire à chaque action sur une annonce, conversations privées, erreurs sans fuite d'information |
| Performance | Pagination de toutes les listes, index sur les filtres courants, images redimensionnées, JavaScript lourd (Three.js, GSAP) chargé uniquement sur la homepage et à la demande |
| Accessibilité | Contrastes WCAG 2.2 AA, navigation clavier, `prefers-reduced-motion` respecté (image fixe à la place de la vidéo et des animations), contrôle de pause pour la vidéo |
| Responsive | Conception mobile d'abord ; expérience mobile soignée |
| SEO | URLs lisibles (`/annonces/{id}-{slug}`), balises meta, sitemap (Phase 10) |
| Internationalisation | Locale `fr` par défaut ; libellés d'énumérations et messages de validation dans `translations/` ; devise stockée par annonce |
| Fiabilité | Migrations versionnées et réversibles ; tests automatisés unitaires et d'intégration |
| Maintenabilité | Logique métier hors des contrôleurs ; conventions dans `DEVELOPMENT_GUIDELINES.md` |
| Dates | Stockées en UTC, affichées à l'heure de Tunis (`Africa/Tunis`) |

## 6. Hors périmètre (version initiale)

- Paiement en ligne, réservation ou séquestre.
- Application mobile native.
- API publique indépendante (un éventuel besoin sera justifié séparément).
- Estimation automatique de la valeur d'un véhicule.
- Plusieurs langues (seul le français est livré ; la structure est prête).

## 7. Direction artistique

**Nom** : AUTOVISION. **Identité** : Dark Premium, dans l'esprit des publicités automobiles haut de gamme (références : Porsche, Mercedes-AMG, BMW).

| Élément | Choix |
|---|---|
| Palette | Noir profond, gris métallique, blanc ; **rouge** en couleur d'accent unique |
| Typographie | Lisible, sobre, hiérarchie marquée (polices à choisir en Phase 3) |
| Mouvement | Animations fluides, micro-interactions maîtrisées ; aucun effet qui dégrade les performances |
| Mobile | Parcours pensé pour le téléphone, pas seulement adapté |

Les design tokens (couleurs, espacements, typographie) seront définis en Phase 3 sous forme de variables CSS.

## 8. Homepage et storyboard vidéo

La homepage est la première expérience utilisateur. Un storyboard cinématique de **10 secondes** en fixe l'ambiance :

| Plage | Plan |
|---|---|
| 00:00 – 00:02 | Une voiture noire apparaît progressivement dans l'obscurité |
| 00:02 – 00:04 | Une voiture sportive rouge traverse un tunnel |
| 00:04 – 00:06 | Un SUV premium approche la caméra |
| 00:06 – 00:08 | Plans rapprochés : phares, jantes, carrosserie |
| 00:08 – 00:10 | Une collection de voitures dans un studio sombre ; apparition du logo AUTOVISION |

Direction visuelle : éclairage cinématique rouge et blanc, reflets réalistes, transitions fluides, mouvements de caméra maîtrisés.

### 8.1 État des assets

| Asset | État au 21/11/2026 |
|---|---|
| Storyboard visuel de référence | **Non présent dans le dépôt** (mentionné dans la conversation, non fourni comme fichier) |
| Vidéo MP4 de 10 secondes | **Version de travail** (22/11/2026, 1280×720, 16:9 seulement) dans `public/media/hero/`, exclue de git. **Non publiable** en l'état : plans 2, 4b et 5 à régénérer (voir `STORYBOARD_PROMPTS.md` §9) |
| Logo AUTOVISION officiel | **N'existe pas encore** dans le dépôt |

Aucun faux logo ni fausse vidéo ne sera créé. La homepage sera construite pour accueillir les vrais assets dès leur livraison (Phase 8).

### 8.2 Spécification d'intégration (Phase 8)

- **Décision du 22/11/2026 : la vidéo est pilotée par le scroll**, elle ne se lance pas toute seule. Le hero reste épinglé pendant que le visiteur fait défiler, et chaque position du scroll affiche l'image correspondante du film. Techniquement, la vidéo est découpée en séquence d'images dessinées sur un canvas (ADR-017).
- Une **image fixe** du plan final est le **repli** : sans JavaScript, si les images manquent, ou si l'utilisateur préfère un mouvement réduit ou économiser ses données.
- Un **overlay sombre** (dégradé) garantit la lisibilité du texte et de la recherche sur tout le film.
- Rien ne bouge sans action du visiteur : il n'y a donc pas de bouton pause.
- Three.js et GSAP/ScrollTrigger sont chargés **à la demande** (import dynamique), uniquement sur la homepage, après le premier rendu ; la page reste utilisable sans eux.
- Le **logo n'est pas dans la vidéo** : le vrai `logo.svg` est posé en HTML par-dessus le plan final et animé par GSAP. Le dernier plan laisse donc une zone vide pour lui.
- Deux versions de la vidéo : **16:9** (bureau) et **9:16** (mobile).
- Livrables, poids cibles, prompts de génération de chaque plan et chorégraphie GSAP : [`STORYBOARD_PROMPTS.md`](STORYBOARD_PROMPTS.md).

## 9. Hypothèses et questions ouvertes

| Sujet | Hypothèse actuelle | À valider |
|---|---|---|
| Durée de vie d'une annonce | Champ `expiresAt` prévu ; durée (ex. 60 jours) non fixée | Phase 4 |
| Nombre d'images par annonce | Limite à définir (proposition : 10) | Phase 4 |
| Numéro de téléphone masqué avant clic | Non décidé | Phase 7 |
| Panneau d'administration : maison ou EasyAdmin | Maison (Twig) par défaut ; EasyAdmin ajouterait une dépendance | Phase 5 |
| Vérification de l'email à l'inscription | Champ `isVerified` prévu | Phase 2 |
| Hébergement et stockage des images | Disque local ; à revoir pour la production | Phase 10 |
