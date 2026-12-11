# AUTOVISION — Cahier des charges

> Version 2.0 (simplifiée), 24 novembre 2026. Le périmètre a été **ramené au niveau du cours** : la version 1.0 (avec comparateur, favoris, messagerie, concessionnaires, signalements) est dans l'étiquette git `v1-complete`. Les décisions sont dans `ARCHITECTURE.md`.

## 1. Contexte et objectifs

AUTOVISION est un catalogue de voitures destiné au **marché tunisien**. Les voitures sont gérées par l'administrateur ; les membres peuvent envoyer une commande simple.

| Élément | Valeur |
|---|---|
| Marché initial | Tunisie |
| Devise | TND (dinar tunisien) |
| Langue principale | Français |
| Identité | Dark Premium (voir §7) |

Objectifs :

1. Permettre aux visiteurs de consulter et rechercher les voitures.
2. Permettre aux membres connectés de commander une voiture et de suivre leurs commandes.
3. Permettre à l'administrateur de gérer les voitures, les commandes et les comptes.

## 2. Acteurs

| Acteur | Description | Rôle Symfony |
|---|---|---|
| Visiteur | Non connecté : consulte le catalogue et s'inscrit | (anonyme) |
| Membre | Compte connecté : passe des commandes et gère son profil | `ROLE_USER` |
| Administrateur | Gère les voitures, commandes, comptes, marques et modèles | `ROLE_ADMIN` |

Un membre consulte et commande ; il ne publie pas de voiture.

## 3. Exigences fonctionnelles

### 3.1 Visiteurs et membres

- Page d'accueil : film au défilement, recherche rapide (marque, modèle, budget), dernières annonces, types de carrosserie.
- Catalogue : filtres (marque, modèle, budget maximum, carrosserie, carburant, boîte, état), 5 tris, pagination de 9 annonces.
- Fiche d'une voiture : photos, caractéristiques, prix en TND et bouton de commande.
- Inscription, connexion, déconnexion ; modification des informations du profil.

### 3.2 Commander

- Envoyer une commande pour une voiture disponible (sans paiement en ligne).
- Consulter le statut de ses commandes dans « Mes commandes ».
- Après acceptation par l'administrateur, voir le numéro de contact associé à la voiture.

### 3.3 Administration

- Ajouter et modifier les voitures ; les rendre disponibles ou indisponibles.
- Accepter ou annuler une commande ; l'acceptation marque la voiture comme vendue.
- Consulter les utilisateurs et désactiver ou réactiver les comptes membres.
- Marques et modèles : ajouter, activer ou désactiver.

## 4. Règles métier

| Id | Règle | Où elle est garantie |
|---|---|---|
| R1 | Un e-mail unique par utilisateur (insensible à la casse) | `User::setEmail()` met en minuscules, index UNIQUE, `UniqueEntity` |
| R2 | Un membre peut commander une voiture disponible | `OrderController` vérifie le statut de la voiture |
| R3 | Seul l'administrateur gère les voitures | Routes `/admin` protégées par `ROLE_ADMIN` |
| R4 | Une commande appartient à un membre et à une voiture | Entité `CarOrder` |
| R5 | Une annonce a une photo principale (la première) | `CarListing::addImage()` / `removeImage()` |
| R6 | Les commandes ne sont accessibles qu'aux membres connectés | `security.yaml` et jeton CSRF |
| R7 | Le prix est positif, le kilométrage n'est pas négatif | Contraintes `Positive` et `PositiveOrZero` dans `CarListing` |
| R8 | Une commande acceptée rend la voiture indisponible | `AdminController` |
| R9 | Un compte désactivé ne peut plus se connecter | `UserChecker` |

Statuts d'une voiture : `published` (disponible) ou `sold` (vendue). Statuts d'une commande : `pending`, `accepted`, `cancelled`.

## 5. Exigences non fonctionnelles

| Domaine | Exigence |
|---|---|
| Sécurité | Mots de passe hachés, CSRF, routes admin protégées, formulaires validés côté serveur et photos contrôlées |
| Performance | Pagination de toutes les listes, index sur les filtres courants, images redimensionnées, JavaScript lourd (Three.js, GSAP) chargé uniquement sur la homepage et à la demande |
| Accessibilité | Contrastes WCAG 2.2 AA, navigation clavier, `prefers-reduced-motion` respecté (image fixe à la place de la vidéo et des animations), contrôle de pause pour la vidéo |
| Responsive | Conception mobile d'abord ; expérience mobile soignée |
| SEO | URLs lisibles (`/annonces/{id}-{slug}`), balises meta |
| Langue | Français ; textes écrits dans les gabarits Twig |
| Fiabilité | Migration versionnée ; vérification par parcours dans le navigateur (pas de tests automatiques) |
| Maintenabilité | Code au niveau du cours ; conventions dans `DEVELOPMENT_GUIDELINES.md` |
| Dates | Stockées en UTC, affichées à l'heure de Tunis (`Africa/Tunis`) |

## 6. Hors périmètre

- Publication de voitures par les membres, paiement en ligne, comparateur, favoris, messagerie, concessionnaires, signalements et modération des annonces.
- Application mobile native ; API publique.
- Estimation automatique de la valeur d'un véhicule.
- Plusieurs langues et plusieurs devises.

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
| Durée de vie d'une annonce | Pas d'expiration | Avec le porteur du projet |
| Nombre et poids des photos | 10 photos de 5 Mo au plus | Avec le porteur du projet |
| Pages juridiques | Absentes (textes et informations de l'entreprise à fournir) | Avant la mise en ligne |
| Mot de passe oublié, vérification de l'e-mail | Non faits (il faut un service d'envoi d'e-mails) | Si le besoin revient |
| Hébergement et stockage des images | Disque local ; à revoir pour la production | Avant la mise en ligne |
