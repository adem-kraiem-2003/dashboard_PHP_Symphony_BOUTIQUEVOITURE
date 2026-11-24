# AUTOVISION — Feuille de route

Mise à jour : 21/11/2026. Les phases sont indépendantes autant que possible ; une phase n'est « terminée » que lorsque **tous** ses critères de validation sont vérifiés.

## 1. Dépendances

```mermaid
flowchart LR
    P1[1 Fondations et données] --> P2[2 Comptes]
    P1 --> P3[3 Design system]
    P2 --> P4[4 Annonces vendeur]
    P3 --> P4
    P4 --> P5[5 Modération et admin]
    P3 --> P6[6 Catalogue et recherche]
    P4 --> P6
    P2 --> P7[7 Favoris, comparateur, messagerie]
    P6 --> P7
    P3 --> P8[8 Homepage immersive]
    P6 --> P8
    P2 --> P9[9 Espace concessionnaire]
    P4 --> P9
    P5 --> P10[10 Statistiques et durcissement]
    P7 --> P10
    P8 --> P10
    P9 --> P10
```

Les phases 2 et 3 peuvent avancer en parallèle ; les phases 5, 6 et 9 aussi, une fois la phase 4 livrée. La phase 8 attend en plus les **vrais assets** (vidéo, logo).

## 2. Phases

### Phase 1 — Fondations et modèle de données *(en cours : voir §3)*

| | |
|---|---|
| Dépend de | — |
| Livrables | Projet Symfony 7.4 ; configuration Doctrine/MySQL, sécurité de base, locale `fr`, traductions ; 8 énumérations ; 11 entités et relations ; contraintes et validateurs ; repositories ; fixtures ; migration initiale ; tests ; documentation |
| Validation | `lint:container` et `lint:yaml` OK ; `doctrine:schema:validate` OK (mapping **et** base synchronisée) ; migration appliquée puis annulée puis réappliquée ; fixtures chargées ; suites `unit` et `integration` vertes |

### Phase 2 — Authentification et comptes

| | |
|---|---|
| Dépend de | 1 |
| Livrables | Inscription, connexion, déconnexion (`form_login`, CSRF, `remember_me`), `UserChecker` (compte désactivé), vérification d'email, réinitialisation du mot de passe, page profil, `access_control` |
| Validation | Un compte peut s'inscrire, se connecter et modifier son profil ; un compte désactivé ne peut pas se connecter ; tests fonctionnels des parcours et des refus |

### Phase 3 — Design system et layout Twig

| | |
|---|---|
| Dépend de | 1 (parallélisable avec 2) |
| Livrables | AssetMapper, design tokens Dark Premium (noir, gris métallique, blanc, accent rouge), typographie, layout de base, navigation responsive, composants (boutons, cartes, formulaires, messages flash), pages d'erreur |
| Validation | Gabarit rendu sur mobile et bureau ; contrastes AA ; aucun JavaScript lourd chargé ; revue visuelle |

### Phase 4 — Annonces vendeur

| | |
|---|---|
| Dépend de | 2, 3 |
| Livrables | `ListingService`, `ImageUploadService`, `ListingVoter`, formulaires (DTO) de création/modification, upload multi-images sécurisé, choix de l'image principale, soumission, suivi du statut, marquage « vendu », limites PHP relevées |
| Validation | Un vendeur crée, modifie et soumet une annonce avec images ; un autre utilisateur ne peut ni la voir en édition ni la modifier (403) ; uploads invalides refusés (type, taille) ; tests unitaires des services, tests fonctionnels |

### Phase 5 — Modération et administration

| | |
|---|---|
| Dépend de | 4 |
| Livrables | `ListingModerationService`, tableau de bord, file de modération, gestion des utilisateurs, des concessionnaires, des marques et modèles, des signalements ; décision EasyAdmin ou administration maison |
| Validation | Un modérateur valide/refuse/suspend ; l'historique est visible ; un non-modérateur reçoit 403 ; tests fonctionnels |

### Phase 6 — Catalogue et recherche

| | |
|---|---|
| Dépend de | 3, 4 |
| Livrables | `SearchService`, filtres avancés, tri, pagination, fiche détaillée, galerie, index de recherche choisis après `EXPLAIN` |
| Validation | Seules les annonces `PUBLISHED` sont visibles ; filtres combinables ; temps de réponse mesuré sur un jeu de données volumineux ; tests |

### Phase 7 — Favoris, comparateur, messagerie, signalement

| | |
|---|---|
| Dépend de | 2, 6 |
| Livrables | `FavoriteService`, comparateur (3 maximum, en session), contact téléphonique, `MessagingService`, `ConversationVoter`, signalement d'annonce |
| Validation | Une conversation n'est lisible que par ses deux participants ; un vendeur ne peut pas s'écrire à lui-même ; le comparateur refuse un 4ᵉ véhicule ; tests |

### Phase 8 — Homepage immersive

| | |
|---|---|
| Dépend de | 3, 6 et des **assets réels** (vidéo MP4 10 s, poster, logo) |
| Livrables | Hero vidéo (muet, autoplay, overlay sombre, poster et repli), collection de véhicules, GSAP/ScrollTrigger, Three.js si justifié, budget de performance |
| Validation | Page utilisable sans JavaScript ni vidéo ; `prefers-reduced-motion` respecté ; mesures de performance mobile documentées |

### Phase 9 — Espace concessionnaire

| | |
|---|---|
| Dépend de | 2, 4 |
| Livrables | Profil public, présentation de l'entreprise, tableau de bord dédié, gestion de plusieurs annonces |
| Validation | Un concessionnaire gère ses annonces et son profil ; page publique indexable ; tests |

### Phase 10 — Statistiques et durcissement

| | |
|---|---|
| Dépend de | 5, 7, 8, 9 |
| Livrables | Statistiques, limitation de débit, expiration automatique des annonces, SEO (sitemap, meta), configuration de production, journalisation, sauvegardes |
| Validation | Audit de sécurité (checklist de `DEVELOPMENT_GUIDELINES.md`) ; scénario de bout en bout ; documentation d'exploitation |

## 3. État de la Phase 1 : **TERMINÉE le 22/11/2026**

| Élément | État |
|---|---|
| Audit du dépôt | Fait : le dossier était vide, aucun travail existant |
| Documentation (6 documents + README) | Fait |
| Projet Symfony 7.4.23 et dépendances | Fait |
| Configuration Doctrine (MySQL 8.0, utf8mb4), sécurité de base, locale `fr`, Twig | Fait |
| Énumérations (8), entités (11), exceptions, repositories (8) | Fait |
| Migration initiale (`migrations/Version20261122105737.php`) | Générée, SQL relu, appliquée, **annulée puis réappliquée** sans erreur |
| `doctrine:schema:validate` avec la base | **OK** : schéma synchronisé avec le mapping |
| Fixtures de développement | **Chargées** : 5 comptes, 15 marques, 62 modèles, 12 annonces dans tous les statuts |
| Tests | **168 verts** (113 unitaires, 40 d'intégration dont 24 de persistance sur MySQL, 15 fonctionnels) |

Base de développement : MySQL 8.0.44 sur le port **3307**, extrait de l'installateur Oracle déjà présent sur le poste (voir `DEVELOPMENT_GUIDELINES.md` §2.2). L'installation officielle (service `MySQL80`, port 3306) reste cassée et n'est plus nécessaire.

## 3 bis. Page d'accueil construite en avance (22/11/2026)

À la demande du porteur du projet, la page d'accueil a été construite avant les Phases 3 et 8, d'après la maquette Google Stitch.

| Élément | État |
|---|---|
| Hero piloté par le scroll (film, mots, repères, recherche) | Fait, vérifié sur ordinateur (1440×900) et mobile (375×812) |
| Sections annonces, carrosseries, manifeste, vendeurs, concessionnaires, pied de page, barre mobile | Fait |
| Annonces à la une | **Lues dans la base** : les 6 annonces publiées les plus récentes (les données d'exemple ont été supprimées) |
| Favoris, comparateur, messagerie, publication d'annonce, espace pro, pages légales, aide | Boutons `data-soon` (« Bientôt disponible ») : à brancher phase par phase |
| Médias du film et photos d'exemple | Versions de travail, hors git : plans 2, 4b et 5 à régénérer, version 9:16 à produire (`STORYBOARD_PROMPTS.md` §9.2) |
| Pages d'erreur 404, 403 et autres codes (`templates/bundles/TwigBundle/Exception/`) | Fait : trois gabarits courts, vérifiés dans le navigateur (ordinateur et mobile) et par 6 tests. Aucun détail technique n'est affiché au visiteur |
| Style de code | **Hybride** (ADR-023), avec la consigne « utiliser les bases » : voir `GUIDE_DE_LECTURE.md` |
| Logo | En attente du fichier officiel : nom en texte dans l'en-tête |
| Mouvement réduit dans un vrai navigateur | Logique en place, **non vérifiée** |

Ce qui reste des Phases 3 et 8 : autres gabarits (formulaires, listes), vrais médias, mesures de performance, logo.

Il n'y a plus de blocage de base de données : les Phases 2 et suivantes peuvent s'appuyer sur MySQL.

## 3 ter. Avancement des phases suivantes (22/11/2026)

**196 tests verts.** Vérifié dans le navigateur sur ordinateur et sur mobile.

| Phase | Ce qui est fait | Ce qui reste |
|---|---|---|
| **2. Comptes** | Inscription (formulaire validé, doublon d'e-mail refusé sans tenir compte de la casse, mot de passe haché), connexion avec protection CSRF et « rester connecté », déconnexion, compte désactivé refusé **et déconnecté sur-le-champ**, page protégée `/compte`, en-tête et barre mobile qui suivent l'état connecté. **Ajouts du 23/11/2026** : modification du profil, changement de mot de passe, désactivation de son compte, limitation des tentatives de connexion (§3 sexies) | **Mot de passe oublié** et **vérification de l'e-mail** : **reportés** (décision du 23/11/2026 : « garder le simple pour le moment », §4) |
| **3. Design** | Mise en page, composants, formulaires (thème Twig), pages d'erreur, accueil | Logo officiel, vraies images du film |
| **6. Catalogue** | `/annonces` : filtres (marque, modèle, budget, carrosserie, carburant, boîte, état, vendeur), 5 tris, pagination de 9, message « aucun résultat », valeurs invalides ignorées ; fiche `/annonces/{id}-{titre}` avec galerie, chiffres clés, appel téléphonique, compteur de vues, adresse unique par annonce (redirection 301) ; seules les annonces publiées sont visibles | Filtres par année et kilométrage, recherche par mot, annonces similaires, SEO (sitemap) |
| **4. Annonces vendeur** | **Publication réelle (23/11/2026)** : formulaire `ListingType` + `ListingData`, envoi et ré-encodage des photos, brouillon ou envoi pour vérification, « Mes annonces » lue en base avec filtres de statut, envoyer, marquer vendue, supprimer un brouillon, `ListingVoter`. Voir §3 quinquies | **Modifier une annonce : fait le 23/11/2026** (§3 septies). Reste : durée de vie des annonces |
| **5. Modération et admin** | **Réel (23/11/2026)** : tableau de bord, modération (publier, refuser avec message), signalements (prendre en charge, traiter, rejeter, suspendre et réactiver l'annonce), utilisateurs (désactiver, réactiver). Voir §3 sexies | **Complété le 23/11/2026** : liste de toutes les annonces, marques et modèles, badge « concessionnaire vérifié » (§3 septies). **Complété ensuite** : notes de traitement d'un signalement, changement de rôle d'un compte (§3 octies) |
| **7. Favoris, comparateur, messagerie, signalement** | **Signalement, favoris, comparateur et messagerie : réels** (23/11/2026, §3 septies) | Notification par e-mail d'un nouveau message (pas d'e-mail pour le moment), masquer le numéro de téléphone avant clic (§4) |
| **8. Accueil immersif** | Hero piloté par le scroll, Three.js optionnel | Vrais médias, mesures de performance |
| **9. Espace concessionnaire** | **Réel** (23/11/2026, §3 septies) : annuaire avec filtres, profil public, création et modification du profil, tableau de bord | **Logo : fait** (§3 octies). Reste : statistiques détaillées |
| **10. Statistiques et durcissement** | **Référencement de base fait (§3 octies)** : `robots.txt`, `sitemap.xml`, adresse canonique, balises Open Graph | Limitation de débit (messages, signalements, inscription), statistiques, configuration de production, vraies pages juridiques |

Les pages dessinées d'abord (§3 quater) sont maintenant toutes branchées sur la base, sauf deux (mot de passe oublié, aide). Prochaine étape conseillée : les textes juridiques et le logo officiel (à fournir par le porteur du projet), puis la fin de la Phase 10 (limitation de débit, statistiques, configuration de production, mise en ligne).

## 3 quater. Pages maquettes (22/11/2026)

**Historique.** Le 22/11/2026, 15 pages ont été dessinées avant leurs données (ADR-028) : mise en page complète, états vides, accès par rôle ; leurs données étaient des exemples (`App\Demo\SampleData`) et leurs boutons affichaient « Bientôt disponible » (`data-soon`). **Le 23/11/2026, elles ont toutes été branchées sur la base** (§3 quinquies, sexies et septies) et `SampleData`, `_vehicle_card.html.twig` et `_sample_notice.html.twig` ont été supprimés.

**Ce qui reste statique** :

| Page | Adresse | Pourquoi |
|---|---|---|
| Mot de passe oublié | `/mot-de-passe-oublie` | Demande l'envoi d'e-mails : reporté (§4). Le formulaire est dessiné et annonce « Bientôt disponible » |
| Centre d'aide | `/aide` | Contenu rédactionnel (questions fréquentes), à relire avec le porteur du projet |

**Pas encore faits** : conditions générales, protection des données, mentions légales et page « Espace professionnel » du pied de page. Elles demandent des textes juridiques et les informations réelles de l'entreprise : ces liens restent des boutons `data-soon`.

## 3 quinquies. Publier une annonce : données réelles (23/11/2026)

**La première page maquette est branchée.** Elle ne montre plus d'exemple et ne contient plus de `data-soon`.

| Élément | Où | Ce qu'il fait |
|---|---|---|
| Formulaire | `src/Form/ListingType.php`, `ListingData.php`, `templates/sell/form.html.twig` (le même gabarit sert à modifier) | Cinq rubriques ; la marque ne sert qu'à filtrer les modèles (`assets/publish.js`) ; erreurs sous chaque champ, page renvoyée en 422 |
| Photos | `src/Service/ListingPhotoStorage.php` | Décode, **redresse** (orientation EXIF lue à la main : l'extension `exif` n'est pas installée), réduit à 1600 px, réécrit en **WebP** sous un nom aléatoire dans `public/uploads/listings/` ; tout ce qui n'est pas image est refusé |
| Règles | `ListingData` | 1 à 10 photos de 5 Mo au plus (JPEG, PNG, WebP), 16 millions de pixels au plus ; région parmi les 24 gouvernorats ; modèle actif seulement |
| Enregistrement | `SellController::new` | « Enregistrer le brouillon » ou « Envoyer pour vérification » (l'annonce passe en attente, avec une ligne d'historique) ; si l'écriture échoue, les photos déjà écrites sont supprimées |
| Mes annonces | `AccountController::listings`, `CarListingRepository::findByOwner` | Les annonces du membre, les plus récentes d'abord, filtrables par statut (`?status=draft`) ; message du modérateur pour une annonce refusée |
| Actions | `SellController::submit`, `sold`, `delete` | Envoyer (brouillon ou refusée), marquer vendue (publiée), supprimer (**brouillon seulement**, avec ses photos) ; chacune en POST avec jeton CSRF et `ListingVoter` (propriétaire seulement, 403 sinon) |

**Modifier** une annonce est fait (§3 septies). Du coup, la règle provisoire « un brouillon doit déjà avoir une photo » a été assouplie : un brouillon peut être enregistré sans photo, mais l'envoi pour vérification en exige au moins une.

**Serveur de développement** : le serveur PHP est lancé avec des limites d'envoi relevées (`.claude/launch.json`, voir `DEVELOPMENT_GUIDELINES.md` §2.5).

## 3 sexies. Administration réelle et authentification (23/11/2026)

**L'administration et l'authentification sont branchées.**

| Élément | Où | Ce qu'il fait |
|---|---|---|
| Accès | `config/packages/security.yaml` | `/admin` : modérateur ou administrateur ; `/admin/utilisateurs` : administrateur seulement ; toutes les actions sont en POST avec jeton CSRF. Les liens « Administration » apparaissent pour les modérateurs (menu du compte, menu mobile, page « Mon compte ») |
| Tableau de bord | `AdminController::dashboard` | Compteurs réels (à modérer, signalements ouverts, publiées, comptes), 3 plus anciennes annonces en attente, 3 derniers signalements |
| Modération | `AdminController::approve`, `reject` | La file des annonces en attente, la plus anciennement **envoyée** en tête (date de la dernière étape vers « en attente »). Publier ; refuser avec un message **obligatoire** (1 000 caractères au plus) que le vendeur lit dans « Mes annonces ». Seule une annonce en attente peut être publiée ou refusée ici. L'historique de modération note qui a fait quoi |
| Signalements | `AdminController::takeReport`, `resolveReport`, `dismissReport`, `suspend`, `reactivate` | Ouvert → en cours → traité ou rejeté (un signalement clos ne se rouvre pas, `ReportStatus`) ; qui et quand sont enregistrés. Depuis la ligne d'un signalement, suspendre une annonce publiée (elle disparaît du catalogue) ou réactiver une annonce suspendue |
| Utilisateurs | `AdminController::disableUser`, `enableUser` | Désactiver (le membre est **déconnecté sur-le-champ** et **ses annonces publiées sont masquées**) ou réactiver (elles reviennent). On ne peut pas désactiver son propre compte |
| Signaler une annonce | `ReportController` | Sur la fiche d'une annonce publiée, pour les **membres connectés** seulement ; motif obligatoire ; pas sa propre annonce ; pas deux signalements non clos du même membre sur la même annonce |
| Profil | `ProfileController`, `ProfileType`, `ChangePasswordType`, `DeactivateAccountType` | Trois formulaires : informations (e-mail unique, ignorant son propre compte), mot de passe (l'ancien est vérifié ; le membre reste connecté), désactivation de son compte (mot de passe demandé ; un administrateur ne peut pas le faire lui-même) |
| Tentatives de connexion | `login_throttling` | 5 échecs en 15 minutes pour la même adresse depuis le même ordinateur : connexion refusée un moment, même avec le bon mot de passe |

**Pas fait, par choix** : **mot de passe oublié** et **vérification de l'adresse e-mail**. Le porteur du projet a demandé de « garder le simple pour le moment » (23/11/2026) : aucun e-mail n'est envoyé, `symfony/mailer` n'est pas installé, et la page `/mot-de-passe-oublie` reste dessinée (§4). Hors périmètre aussi : changement de rôle d'un compte, notes de traitement d'un signalement.

## 3 septies. Favoris, comparateur, concessionnaires, messagerie, modification (23/11/2026)

**498 tests verts** à la création de cette section (527 après §3 octies). Les pages dessinées d'abord sont branchées sur la base ; il n'y a plus de données d'exemple dans le site.

| Fonction | Où | Ce qu'elle fait |
|---|---|---|
| Favoris | `FavoriteController`, `FavoriteRepository` | Le cœur d'une carte ou de la fiche ajoute ou retire l'annonce (POST, jeton CSRF) ; `/favoris` liste les annonces **encore publiées** du membre ; un visiteur voit un cœur qui mène à la connexion. Un seul favori par couple membre + annonce |
| Comparateur | `CompareController`, `Service/CompareList` | Liste **en session**, 3 annonces au plus (une quatrième est refusée avec un message) ; `/comparer` met côte à côte les caractéristiques ; la liste ne démarre pas de session pour un visiteur qui n'a rien ajouté |
| Cartes et fiche | `Twig/ListsExtension` | Fonctions Twig `favorite_ids()`, `compare_ids()`, `unread_messages()` : une seule requête par page, résultat gardé pour la requête |
| Annuaire des concessionnaires | `DealerController`, `DealerProfileRepository` | `/concessionnaires` avec filtres (nom, ville) ; `/concessionnaires/{slug}` : profil public et stock = annonces publiées du concessionnaire |
| Espace pro | `ProController` | Un membre **crée lui-même** son espace (`/compte/pro/creer` : société, téléphone, ville ; adresse unique générée), le modifie (`/compte/pro/profil`) et lit son tableau de bord (`/compte/pro` : annonces publiées et en attente, vues, 4 dernières annonces, liste de ce qui manque à son profil public). Après la création, la session est rafraîchie pour que `ROLE_DEALER` s'applique tout de suite |
| Messagerie | `MessageController`, `ConversationRepository`, `ConversationVoter` | « Contacter le vendeur » sur la fiche ouvre (ou retrouve) **la** conversation de l'acheteur sur cette annonce ; `/messages` liste les conversations, `/messages/{id}` les échanges ; seuls l'acheteur et le vendeur y accèdent (403 pour tout autre, **administrateur compris**) ; messages « non lus » et pastille dans le menu du compte ; on ne peut pas s'écrire à soi-même |
| Modifier une annonce | `SellController::edit`, `ListingType` (option `listing`), `ListingData::from/copyTo`, `templates/sell/form.html.twig` | Possible pour un brouillon, une annonce en attente, refusée ou **publiée** (vendue, suspendue et expirée sont closes). Photos : on coche celles à retirer et on en ajoute ; 10 au plus en tout, une au moins dès que l'annonce a quitté l'état de brouillon. Brouillon ou refusée : « Envoyer / renvoyer pour vérification ». **Une annonce publiée qui est modifiée repasse « en attente »** : elle disparaît du catalogue jusqu'à une nouvelle relecture, et le formulaire le dit. Les fichiers retirés sont effacés du disque **après** l'écriture en base ; si elle échoue, les nouveaux fichiers sont effacés |
| Administration : toutes les annonces | `AdminController::listings` | `/admin/annonces` : recherche et filtre par statut, sur tous les statuts ; suspendre ou réactiver depuis la ligne |
| Administration : marques et modèles | `AdminCatalogueController` (administrateur seulement) | `/admin/marques` : ajouter une marque ou un modèle, **désactiver** (jamais supprimer : les clés étrangères sont en `RESTRICT`) ; un modèle désactivé n'est plus proposé à la publication |
| Concessionnaire vérifié | `AdminController::verifyDealer` | Un administrateur donne ou retire le badge « vérifié » (`DealerProfile.verifiedAt`) |

**Pas fait** : notification par e-mail d'un message (pas d'e-mail pour le moment), durée de vie et expiration des annonces. Le reste de la liste initiale (notes de signalement, rôles, logo, référencement) est fait : §3 octies.

## 3 octies. Notes de signalement, rôles, logos, référencement (23/11/2026)

**527 tests verts** (535 avec les finitions ci-dessous). Dernières pièces de la liste « reste à faire » qui ne dépendaient pas du porteur du projet.

| Fonction | Où | Ce qu'elle fait |
|---|---|---|
| Note de traitement | `AdminController::moveReport`, `templates/admin/reports.html.twig` | « Clore le signalement » ouvre un petit formulaire : une note facultative (1 000 caractères au plus) et deux boutons, « Marquer comme traité » ou « Rejeter ». La note est gardée dans `Report.resolutionNote` et montrée dans la ligne du signalement. Une note trop longue ne change rien |
| Changement de rôle | `AdminController::changeRole`, `templates/admin/users.html.twig` | Administrateur seulement. Un menu (Membre, Modérateur, Administrateur) et un bouton « Changer » par compte, **sauf pour le sien** (sinon le site pourrait se retrouver sans administrateur). Un seul rôle est stocké : le plus haut ; la hiérarchie fait le reste. **Le compte modifié est déconnecté tout de suite** : `User::isEqualTo` compare maintenant les rôles stockés (un modérateur rétrogradé ne garde pas ses droits jusqu'à la fin de sa session) |
| Logo du concessionnaire | `ProController`, `DealerProfileType` (champ `logo`, case `removeLogo`), `DealerProfileData` | JPEG, PNG ou WebP, 2 Mo au plus, ré-encodé en **WebP de 400 px au plus** en gardant la transparence, nom aléatoire, dossier `public/uploads/logos/`. Un nouveau logo remplace l'ancien (l'ancien fichier est effacé **après** l'écriture en base), une case permet de le retirer. Affiché dans l'annuaire et sur la page du concessionnaire, dans un cadre rond sur fond clair ; sans logo, l'initiale de l'entreprise reste |
| `robots.txt` | `SeoController::robots` | Interdit les parties privées (`/admin`, `/compte`, `/messages`, `/favoris`, `/comparer`, `/connexion`, `/inscription`, `/mot-de-passe-oublie`, `/annonces/nouvelle`) et donne l'adresse du plan du site |
| `sitemap.xml` | `SeoController::sitemap`, `CarListingRepository::findForSitemap` | Les 4 pages publiques, **chaque annonce publiée** d'un compte actif (avec sa date de modification) et chaque concessionnaire actif. Un brouillon, une annonce en attente, suspendue ou vendue, ou celle d'un compte désactivé n'y figurent jamais |
| Adresse canonique et Open Graph | `templates/base.html.twig`, `templates/listing/show.html.twig` | Chaque page indique son adresse **sans filtres** (`/annonces?body=suv` → `/annonces`) et les balises `og:` (titre, description, adresse, langue) ; la fiche d'une annonce ajoute sa photo principale. Une page d'erreur n'a pas de route, donc pas d'adresse canonique |

**Finitions demandées ensuite (23/11/2026)** :

| Fonction | Où | Ce qu'elle fait |
|---|---|---|
| Couleur au sélecteur | `ReferenceCatalogue::COLORS`, `ListingType`, `templates/sell/form.html.twig` | La couleur se choisit parmi **14 pastilles** (Blanc, Noir, Gris, Argent, Bleu, Rouge, Vert, Jaune, Orange, Marron, Beige, Bordeaux, Violet, Or) ou « Non précisée », au lieu d'un mot libre : « Rouge » s'écrit toujours pareil. Le nom reste la valeur stockée (aucune migration). Une annonce écrite avant la liste (ex. « Gris anthracite ») garde sa couleur : elle est proposée comme un choix de plus à la modification |
| Pastille de couleur | `FormatExtension::colorSwatch`, fiche d'annonce, comparateur | La couleur s'affiche avec un petit rond de sa teinte |
| Espace admin visible | `templates/partials/_site_header.html.twig`, `assets/styles/app.css` | Un bouton **« Administration »** dans l'en-tête, sur toutes les pages, pour les modérateurs et les administrateurs (auparavant le lien n'était que dans le menu mobile et sur « Mon compte »). Le menu complet de l'en-tête commence à 1320 px pour eux (1180 px pour les autres), faute de quoi la barre déborde ; en dessous, le lien est dans le menu burger |

**Ce qui n'est pas fait dans la Phase 10** : limitation de débit des messages, signalements et inscriptions ; données structurées (schema.org) ; configuration de production (`APP_ENV=prod`, en-têtes de sécurité, sauvegardes) ; page de statistiques détaillées.

## 4. Décisions ouvertes

| Décision | Phase | Options |
|---|---|---|
| ~~Administration maison ou EasyAdmin~~ | 5 | **Décidé : maison** (ADR-033, 042) : aucune dépendance ajoutée |
| Durée de vie des annonces | 4 | À fixer avec le porteur du projet |
| Plafond de photos (10) et taille maximale (5 Mo) | 4 | **Valeurs provisoires** appliquées par `ListingData` ; à confirmer |
| Masquer le numéro de téléphone avant clic | 7 | Réduit le scraping ; ajoute un appel |
| Three.js sur la homepage | 8 | À décider sur la base d'un prototype et d'une mesure de performance |
| Stockage des images en production | 10 | Disque local, ou stockage objet |
| **Envoi d'e-mails** (mot de passe oublié, vérification de l'adresse, notification de refus ou de message) | 2 | **Reporté sur demande du porteur du projet** (« garder le simple pour le moment », 23/11/2026). Pour le faire : un service d'envoi (SMTP ou fournisseur) et une adresse d'expédition à fournir ; en développement, un serveur de test local suffit. Tant que ce n'est pas fait, **un mot de passe perdu n'est pas récupérable** par l'application |
