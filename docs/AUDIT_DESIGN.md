# Audit de design

Date : 24/11/2026. **Mise à jour le même jour : les points A1, A2, B1, B2, B3, C1, C2, C3 et C6 sont corrigés (section 6). Restent B4 (textes juridiques à fournir), C4 et C5 (photos et logo à fournir), et D.** Périmètre : le site tel qu'il tourne en développement (accueil, catalogue, fiche d'annonce, concessionnaires, comparateur, aide, formulaire de publication, espace membre, administration), sur ordinateur (1440 px) et sur mobile (390 px). Aucun code n'a été modifié pour cet audit.

Méthode : lecture de chaque page dans le navigateur, puis un script de mesure sur 16 pages (contraste WCAG, taille du texte, zones de toucher, noms accessibles, débordement horizontal, tirets longs, séparateurs), puis relecture des feuilles de style (jetons, rayons, mouvement, focus). Grille : le skill « design-taste-frontend » (anti-slop), appliqué avec discernement : les consignes propres à React et Tailwind ne s'appliquent pas à ce projet Twig.

## 1. Lecture du brief

**Marketplace automobile pour acheteurs et vendeurs tunisiens, langue visuelle « Dark Premium » décidée avec le porteur du projet (maquette Stitch), famille cinéma sombre.**

Réglages retenus pour juger : variance 7, mouvement 6, densité 4. L'accueil est une page de marque (film au défilement) et le reste est un produit (catalogue, formulaires, administration) : ces deux moitiés n'obéissent pas aux mêmes règles. Les règles de page d'accueil sont appliquées à l'accueil seulement.

**Choix du projet que l'audit ne remet pas en cause** : thème sombre unique (`color-scheme: dark`), police unique Archivo, accent rouge unique, film image par image au défilement (ADR-017). Ils sont cohérents et tenus partout.

## 2. Verdict

**Une base solide, avec trois défauts qui se voient tout de suite.**

La base : jetons CSS (couleurs, rayons, police) appliqués partout, un seul accent, aucune dérive de style entre les pages, formulaires propres (libellé au-dessus, erreur en dessous), états vides prévus, vraies photos, aucun faux écran dessiné en `<div>`, zéro tiret long, un seul `h1` par page, focus clavier visible globalement, mouvement réduit géré globalement, aucun débordement horizontal sur les 16 pages mesurées, menu sur une ligne (73 px).

Les trois défauts qui se voient : **l'accueil ne dit rien dans son premier écran** (surtout sur mobile), **le rouge utilisé comme texte est trop pâle** (toutes les pages), **les pages juridiques n'existent pas** (3 boutons morts dans le pied de page de chaque page).

## 3. Constats par priorité

### P0 : bloquants pour la première impression

**A1. Le premier écran de l'accueil n'a ni promesse, ni action, et sur mobile il est presque vide.** *(corrigé)*
- La phrase « Trouvez votre prochaine voiture. » n'apparaît qu'à la seconde 7,9 du film, c'est-à-dire après près de 90 % du défilement (`CUES.title = 7.9` sur 9 secondes dans `assets/home/hero.js`) ; le premier mot n'arrive qu'à 2,2 secondes. Avant, l'écran montre des mots seuls (« DÉCOUVREZ. », « COMPAREZ. », « CHOISISSEZ. »).
- L'image d'ouverture est presque noire (un petit trait au centre). Sur ordinateur, la recherche est visible en bas ; **sur mobile et tablette, elle n'arrive qu'avec le dernier plan** (`searchRevealed`, seconde 8,3) : le premier écran est noir, avec l'en-tête, cinq pastilles « 01 02 03 04 05 » et la barre du bas.
- Un indice « Faites défiler pour explorer » et des étapes numérotées « 01 INTRO, 02 DÉCOUVRIR... » complètent le décor. Ce sont deux signaux que le skill classe comme parures d'agence (indice de défilement, numérotation) : l'utilisateur sait défiler.
- **Correction proposée** : garder le film, mais afficher dès l'image 0 la phrase d'accroche (le `h1`, 2 lignes au plus) et un seul appel à l'action visible sans défiler. Choisir comme première image un plan déjà éclairé (le poster existe : `hero-poster`). Sur mobile, laisser la recherche visible dès le début. Retirer l'indice de défilement et les numéros des étapes (les libellés « Intro, Découvrir... » suffisent, ou rien).

**A2. Administration sur mobile : la ligne de rôle déborde de la carte (défaut introduit par la dernière livraison).** *(corrigé)*
- Sur `/admin/utilisateurs` à 390 px, le menu de rôle et le bouton « Changer » dépassent à droite (le bouton est coupé : « Chang… »), et l'adresse e-mail longue est coupée.
- **Correction** : `flex-wrap: wrap` et `min-width: 0` sur `.role-form` et sur les cellules ; passer le bouton sous le menu quand la place manque.

### P1 : accessibilité et confiance

**B1. Le rouge en texte échoue au contraste (3,8:1 pour 4,5:1 exigé).** *(corrigé)*
- Touché : le petit titre au-dessus de chaque page (`.eyebrow`, 12 px, présent sur toutes les pages), les titres de la foire aux questions, l'onglet actif de la barre mobile (10,4 px).
- Cause : `--av-red` (#d4232f) est bon comme fond (le blanc dessus fait 4,6:1) mais trop sombre comme texte sur #0b0b0d.
- **Correction** : un second jeton `--av-red-text: #ee4b55` (environ 5,4:1) pour tout texte rouge ; garder #d4232f pour les boutons et les fonds.

**B2. Texte sous 12 px.** *(corrigé)*
- Catalogue : 27 éléments (étiquettes de photo 10,9 px, « PRIX » 10,9 px, étiquettes de recherche 11,2 px, barre mobile 10,4 px). Administration : 88 éléments sur `/admin/marques`.
- **Correction** : plancher à 12 px pour le texte courant (11 px toléré pour la barre du bas).

**B3. Zones de toucher trop petites sur mobile.** *(corrigé)*
- Boutons cœur et comparer des cartes : 36 × 36 px (18 par page de catalogue) ; boutons « Détails » : 104 × 38 px ; liens du pied de page : 16 à 22 px de haut.
- **Correction** : 44 px de côté au moins pour les boutons icône (zone de clic agrandie sans agrandir l'icône), 44 px de haut pour « Détails » et les liens du pied de page.

**B4. Trois boutons morts dans le pied de page de chaque page.** *(à faire : il faut les textes)*
- « Conditions générales », « Protection des données », « Mentions légales » affichent « Bientôt disponible » (`data-soon`). Sur une place de marché qui collecte des téléphones et des messages, ces pages sont obligatoires et les visiteurs les cherchent.
- **Correction** : écrire les trois pages (textes et informations de l'entreprise à fournir, déjà notés dans la ROADMAP). En attendant, c'est le premier point de confiance qui manque.

### P2 : finition

**C1. Le catalogue pose neuf filtres d'un coup.** *(corrigé)* Sur ordinateur, « Trier par » est seul sur une troisième ligne ; sur mobile, le panneau de filtres occupe plus d'un écran avant la première annonce. Proposition : trois filtres visibles (marque, modèle, budget) et un bouton « Plus de filtres » qui déplie les six autres ; le tri à côté du nombre de résultats ; sur mobile, un tiroir « Filtres ».

**C2. Cartes d'annonce : trop de choses sur la photo, et des puces comme séparateurs.** *(corrigé)*
- Sur chaque photo : l'étiquette « Concessionnaire / Particulier », le cœur et le bouton comparer. La ligne de détails sépare année, kilométrage, carburant et boîte par des « • » (27 sur une page de catalogue).
- Proposition : ne garder que le cœur sur la photo ; mettre le type de vendeur dans la ligne du lieu ; montrer année, kilométrage, carburant et boîte avec quatre petites icônes plutôt que des puces.

**C3. Trop de petits titres sur l'accueil.** *(corrigé)* Cinq pour six sections (« Sélection », « Notre engagement », « Espace vendeurs », « Professionnels » et celui du film), alors qu'un tous les trois blocs suffit. Le titre de la section dit déjà de quoi elle parle. Proposition : en garder deux au plus (par exemple « Notre engagement » et « Professionnels »), supprimer les autres.

**C4. Photos de démonstration à remplacer avant la mise en ligne** *(à faire : fichiers à fournir)* (déjà dans les points bloquants de la mémoire du projet) : plusieurs images montrent des marques réelles (VW, Porsche, Mercedes, Lamborghini, Aston Martin), l'une garde une barre de fenêtre d'application en haut et en bas (fiche Golf).

**C5. Pas de logo ni d'icône d'onglet.** *(à faire : fichier officiel à fournir)* Le nom est écrit en texte dans l'en-tête et `rel="icon"` pointe vers `data:,`. En attente du fichier officiel (déjà noté). Dès réception : logo SVG dans l'en-tête, icône d'onglet, image de partage Open Graph.

**C6. Système de rayons presque tenu.** *(corrigé)* Jetons `--av-radius-card` (12 px) et `--av-radius-field` (8 px) plus la pilule (999 px) couvrent 48 usages ; restent 15 valeurs écrites en dur (16 px sur les panneaux et les cartes de connexion, 14 px sur les bulles de messagerie, 8 px et 6 px épars). Proposition : un jeton `--av-radius-panel: 16px` et remplacer les valeurs en dur (règle « une seule échelle de rayons »).

### P3 : à noter

**D1. Thème sombre unique.** Le skill recommande deux thèmes. Ici, c'est l'identité de la marque : choix conscient, à garder. À prévoir seulement si un retour d'usage le demande (lecture en plein soleil sur mobile, par exemple).

**D2. Pas de données structurées** (schema.org `Vehicle` et `Offer`) sur la fiche d'annonce : utile pour le référencement, à ajouter avec le reste de la Phase 10.

## 4. Grille de contrôle (extrait pertinent du skill)

| Contrôle | Résultat |
|---|---|
| Zéro tiret long | Réussi : 0 sur 16 pages et dans les gabarits et traductions |
| Un thème, un accent, une police | Réussi |
| Menu sur une ligne, 80 px au plus | Réussi : 73 px |
| `h1` unique par page, ordre des titres | Réussi |
| Contraste des boutons | Réussi : blanc sur rouge 4,6:1 |
| Contraste du texte rouge | **Échec** (B1) |
| Taille minimale du texte | **Échec** (B2) |
| Zones de toucher | **Échec** (B3) |
| Hero : titre, promesse et action dans le premier écran | **Échec** (A1) |
| Pas d'indice de défilement, pas d'étapes numérotées | **Échec** (A1) |
| Limite de petits titres (1 pour 3 sections) | **Échec** sur l'accueil (C3), réussi ailleurs |
| Pas de faux écran en `<div>`, vraies images | Réussi, avec les réserves de C4 |
| Boutons morts | **Échec** (B4) |
| Formulaires : libellé au-dessus, erreur en dessous, contraste des textes | Réussi (les textes d'aide ont été mesurés ; les textes de substitution des champs ne l'ont pas été) |
| États vides, chargement, erreur | Réussi pour les vides et les erreurs ; pas de squelette de chargement |
| Mouvement réduit | Réussi (règle globale et poster fixe) |
| Focus clavier visible | Réussi (règle globale `:focus-visible`) |
| Débordement horizontal (16 pages, 2 largeurs) | Réussi au niveau de la page ; **échec** localement sur `/admin/utilisateurs` mobile (A2) |
| Cohérence des rayons | Presque (C6) |
| Séparateurs « • » | À réduire (C2) |

## 5. Plan d'action conseillé

| Ordre | Travail | Effet | Taille |
|---|---|---|---|
| 1 | A1 : accroche et action dès le premier écran, recherche visible sur mobile, retrait de l'indice et des numéros | Première impression | Moyenne |
| 2 | A2 : ligne de rôle qui passe à la ligne | Défaut visible | Petite |
| 3 | B1 : jeton `--av-red-text` | Lisibilité de toutes les pages | Petite |
| 4 | B2 et B3 : 12 px au minimum, 44 px de zone de toucher | Mobile | Petite à moyenne |
| 5 | C1 et C2 : filtres repliés, cartes allégées | Catalogue | Moyenne |
| 6 | C3 et C6 : petits titres, jeton de rayon | Cohérence | Petite |
| 7 | B4 : pages juridiques | Confiance (dépend des textes) | À fournir |
| 8 | C4 et C5 : photos, logo, icône (dépend des fichiers) | Mise en ligne | À fournir |

## 6. Corrections faites (24/11/2026)

| Point | Ce qui a été fait | Vérifié |
|---|---|---|
| A1 | Le titre, la ligne d'explication et (sur mobile et tablette) la recherche sont à l'écran dès la première image, comme une carte de titre d'ouverture (`assets/home/hero.js` : le titre apparaît tout seul au chargement, s'écarte à 1,8 s pour laisser la place aux trois mots, revient avec le dernier plan). Retirés : l'indice « Faites défiler pour explorer » et les numéros « 01 à 05 » des étapes ; les étapes (libellés seuls) ne s'affichent plus sur mobile, où elles n'étaient que des chiffres. Le film, ses images et ses mots sont inchangés | Navigateur, mobile (opacité du titre et de la recherche mesurée à 6 moments du film) et ordinateur ; test `HomeControllerTest::testHeroOpensWithItsHeadlineAndItsSearchNotWithAScrollHint` |
| A2 | `.role-form` passe à la ligne (`flex-wrap`), les cellules de tableau cassent les longues adresses (`overflow-wrap`) | Navigateur, 390 px |
| B1 | Nouveau jeton `--av-red-text` (#ee4b55, 5,4:1) pour les quatre règles qui écrivent du texte en rouge (petit titre de page, titres de l'aide, groupes du comparateur, onglet actif de la barre mobile). `--av-red` reste pour les fonds, bordures et icônes | Script de mesure : 0 échec de contraste sur 11 pages (avant : 1 à 2 par page) |
| B2 | Plancher de 12 px (11 px pour la barre du bas) : 12 règles relevées | Script de mesure : 0 texte sous 11 px |
| B3 | Boutons ronds des cartes : zone de 44 px (36 px visibles) ; boutons `--small`, boutons d'icône de l'en-tête, pagination, liens de retour, liens du pied de page, titres de cartes, « Signaler » : 44 px sur mobile et écrans tactiles | Script de mesure sur mobile : 0 cible sous 44 px sur 7 pages (avant : jusqu'à 46 par page) |

### Finitions (24/11/2026, suite)

| Point | Ce qui a été fait | Vérifié |
|---|---|---|
| C1 | Le catalogue montre quatre champs (marque, modèle, budget, tri) et un bouton « Plus de filtres » qui déplie les cinq autres (carrosserie, carburant, boîte, état, vendeur) : un simple `<details>`, sans script. Il s'ouvre tout seul quand un de ces filtres est utilisé, et son titre compte les filtres actifs (« Plus de filtres (2) »). Sur mobile, le panneau passe d'environ 700 px à 304 px et la première annonce est visible dans le premier écran | Navigateur (ordinateur et mobile) ; test `ListingPagesTest::testSecondaryFiltersAreFoldedAwayUntilOneIsUsed` |
| C2 | La photo d'une carte ne porte plus que les deux boutons ronds. Le type de vendeur est à droite de la ville ; année, kilométrage, carburant et boîte sont quatre éléments avec icône (deux par ligne), sans puces. Cinq icônes MDI importées (calendrier, compteur, pompe, levier de vitesse, tri) | Navigateur ; test `ListingPagesTest::testCardKeepsTheButtonsOnThePhotoAndShowsTheSpecsWithIcons` |
| C3 | Les petits titres des sections « Sélection », « Espace vendeurs » et « Professionnels » sont retirés : l'accueil en garde deux (celui de la carte d'ouverture et « Notre engagement ») | Mesure : 2 sur l'accueil ; test `HomeControllerTest::testHomepageKeepsFewSmallHeadingsAboveItsSections` |
| C6 | Nouveau jeton `--av-radius-panel` (16 px) ; 14 valeurs écrites en dur remplacées par les jetons. Seule exception documentée : la queue de 4 px des bulles de messagerie | Recherche dans les feuilles de style |
