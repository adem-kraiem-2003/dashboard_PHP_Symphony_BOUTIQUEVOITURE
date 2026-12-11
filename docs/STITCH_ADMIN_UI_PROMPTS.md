# Prompts Stitch — interface d’administration AUTOVISION

Ce document contient des prompts à copier dans Stitch pour repenser visuellement les écrans d’administration existants.

## Objectif et méthode

- Améliorer la présentation, la lisibilité, la hiérarchie visuelle et l’usage sur mobile.
- Garder strictement les fonctions et les données déjà présentes dans AUTOVISION.
- Générer les écrans **un par un** dans Stitch, plutôt que de demander toutes les pages en une seule génération.
- Joindre, si possible, une capture de l’écran actuel correspondant comme référence.
- Utiliser le prompt commun ci-dessous avec le prompt détaillé de la page choisie.

Les templates actuels sont sous `templates/admin/`, sauf la connexion qui se trouve dans `templates/security/login.html.twig`.

## Carte des écrans existants

| Écran | Route existante | Template |
|---|---|---|
| Liste des voitures | `/admin` (`admin_cars`) | `templates/admin/cars.html.twig` |
| Ajouter une voiture | `/admin/voitures/nouvelle` (`admin_car_new`) | `templates/admin/car_form.html.twig` |
| Modifier une voiture | `/admin/voitures/{id}/modifier` (`admin_car_edit`) | `templates/admin/car_form.html.twig` |
| Liste des commandes | `/admin/commandes` (`admin_orders`) | `templates/admin/orders.html.twig` |
| Détail d’une commande | `/admin/commandes/{id}/details` (`admin_order_show`) | `templates/admin/order_show.html.twig` |
| Liste des clients | `/admin/utilisateurs` (`admin_users`) | `templates/admin/users.html.twig` |
| Détail d’un client | `/admin/utilisateurs/{id}/details` (`admin_user_show`) | `templates/admin/user_show.html.twig` |
| Marques et modèles | `/admin/marques` (`admin_brands`) | `templates/admin/brands.html.twig` |
| Connexion administrateur | `/connexion` (`app_login`) | `templates/security/login.html.twig` |

Il n’existe actuellement ni écran de tableau de bord séparé, ni création de commande depuis l’administration, ni création ou suppression de client depuis l’administration.

---

## Prompt commun

Copier ce texte au début de chaque prompt de page :

```text
Tu conçois l’interface de l’application AUTOVISION, un back-office automobile utilisé par un administrateur. Crée uniquement une proposition UI/UX pour la page demandée. Le texte de l’interface doit être en français.

CONTRAINTE ABSOLUE — NE PAS CHANGER LES FONCTIONNALITÉS :
- N’ajoute, ne supprime et ne renomme aucune fonction métier, action, route, champ, donnée, filtre ou règle.
- N’invente pas de tableau de bord, statistiques, recherche, tri, export, suppression, création de commande, création de compte ou autre outil qui n’est pas explicitement mentionné dans le prompt de la page.
- Garde les libellés, statuts, liens et boutons existants. Tu peux améliorer leur hiérarchie visuelle, leur placement et leur apparence, mais pas leur résultat ni leur sens.
- N’ajoute aucun champ de formulaire. Ne remplace pas un formulaire par une action différente.
- Les données peuvent être longues, absentes ou nombreuses. Prévois visuellement les états vides et les textes d’erreur indiqués, sans créer de nouveaux états métier.
- La sortie servira de référence visuelle pour des templates Twig/Symfony existants ; privilégie des composants d’interface simples, reproductibles et réalistes plutôt que des interactions propres à un framework frontend.

IDENTITÉ VISUELLE :
- Marque AUTOVISION, administration automobile professionnelle, sobre et contemporaine.
- Thème sombre déjà utilisé : fond principal noir profond #0b0b0d, surfaces graphite #141519 et #181920, séparateurs gris acier #24262c / #343842, texte clair #f1f1ee, texte secondaire lisible #c4c7cd / #8f939b.
- Rouge AUTOVISION #d4232f pour les actions principales et accents de marque ; rouge texte clair #ee4b55 pour du texte rouge sur fond sombre. Réserve le rouge aux éléments importants.
- Typographie sans-serif nette, hiérarchie visible, alignements précis, espaces réguliers, panneaux simples, bordures fines et rayons modérés.
- Évite les dégradés décoratifs, le glassmorphism, les grandes illustrations, les couleurs néon, les ombres lourdes et les cartes KPI qui ne correspondent pas aux données de la page.

COQUILLE PARTAGÉE DES PAGES ADMIN CONNECTÉES :
- En-tête compact : AUTOVISION / Administration à gauche ; bouton « Déconnexion » à droite.
- Navigation latérale avec exactement ces quatre entrées : « Voitures », « Commandes », « Clients », « Marques et modèles ».
- Met en évidence la section active sans cacher les autres.
- Le contenu de la page s’affiche dans la zone principale à droite de la navigation.
- Préserve une présentation claire des messages flash de succès ou d’erreur au-dessus du contenu.
- Sur petit écran, adapte la navigation et les panneaux de façon lisible sans supprimer aucune entrée ni action.

ACCESSIBILITÉ ET RESPONSIVE :
- Fournis des contrastes suffisants et ne code jamais un statut par la couleur seule : garde son libellé textuel.
- Labels de champs toujours visibles ; focus clavier évident ; boutons et liens faciles à distinguer et à toucher.
- Ordinateur : maquette de référence autour de 1440 px de large. Prévois aussi les adaptations tablette et mobile autour de 390 px.
- Les textes longs, noms de voitures et adresses e-mail doivent pouvoir revenir à la ligne sans déborder.

Ne génère que l’écran demandé et ses états visuels explicitement listés. N’invente pas de fonctionnalités ou de contenu métier.
```

---

## 1. Liste et gestion des voitures

**Référence :** `templates/admin/cars.html.twig`  
**Route :** `/admin`  
**Section active :** Voitures

```text
PAGE : LISTE DES VOITURES DE L’ADMINISTRATION AUTOVISION

Crée la page de gestion des voitures. C’est la page principale de l’administration, et non un tableau de bord analytique.

CONTENU À CONSERVER :
1. Petit repère de section « Administration ».
2. Titre principal « Voitures ».
3. Bouton principal « Ajouter une voiture », qui mène au formulaire existant.
4. Recherche par un seul mot ou groupe de mots, dans un champ intitulé « Rechercher une voiture ». Le placeholder actuel est « Titre, marque, modèle ou ville ». Le formulaire utilise GET et conserve le terme saisi.
5. Bouton « Rechercher ». Lorsque le terme de recherche n’est pas vide, lien « Effacer » qui revient à la liste non filtrée.
6. Texte du nombre de voitures trouvées.
7. Liste paginée de voitures, avec un maximum de 10 éléments par page.
8. Navigation de pagination « Précédent », « Page X sur Y » et « Suivant », seulement lorsque plusieurs pages existent. Garder la recherche lorsqu’on change de page.

INFORMATIONS DE CHAQUE VOITURE :
- Image principale si elle existe ; sinon emplacement neutre indiquant visuellement qu’il n’y a pas d’image.
- Titre de l’annonce.
- Prix en TND, ville et année.
- Disponibilité sous forme de libellé « Disponible » ou « Indisponible ».
- Bouton « Modifier ».
- Bouton de disponibilité : « Marquer vendue » si la voiture est publiée/disponible ; « Rendre disponible » sinon.

ÉTATS À REPRÉSENTER :
- Liste avec plusieurs voitures.
- Résultat vide sans recherche : « Aucune voiture dans le catalogue. »
- Recherche sans résultat : « Aucune voiture ne correspond à cette recherche. »
- Recherche active avec son terme affiché et le lien « Effacer ».
- Un état où le bouton de disponibilité est « Marquer vendue » et un autre où il est « Rendre disponible ».

ORGANISATION VISUELLE :
- En haut, titre et bouton « Ajouter une voiture » clairement visibles.
- Place le champ de recherche dans une barre compacte avec son bouton.
- Chaque ligne ou carte doit montrer rapidement la photo, le titre et les détails utiles ; sépare visuellement l’action « Modifier » de l’action de disponibilité.
- Utilise une disposition suffisamment dense pour administrer plusieurs voitures, mais lisible.
- La pagination reste sous la liste et indique clairement la page actuelle.

NE PAS AJOUTER :
- Statistiques de chiffre d’affaires, nombre de ventes ou cartes KPI.
- Recherche avancée, filtres par statut, marque, prix ou année.
- Tri, sélection multiple, suppression ou export.
- Page de détail voiture distincte : elle n’est pas présente dans les actions de cet écran.
```

---

## 2. Formulaire d’ajout ou de modification d’une voiture

**Référence :** `templates/admin/car_form.html.twig`  
**Routes :** `/admin/voitures/nouvelle` et `/admin/voitures/{id}/modifier`  
**Section active :** Voitures

```text
PAGE : FORMULAIRE ADMINISTRATEUR D’AJOUT OU DE MODIFICATION D’UNE VOITURE

Cette même page sert dans deux contextes. En mode ajout, afficher « Ajouter une voiture ». En mode modification, afficher « Modifier une voiture ». Ne pas inventer d’étapes différentes entre les deux modes.

CONSERVER EXACTEMENT CES CHAMPS, DANS CET ORDRE :
1. « Marque et modèle » : choix regroupés visuellement par marque ; seuls les modèles actifs des marques actives sont proposés.
2. « Titre ».
3. « Description ».
4. « Prix (TND) ».
5. « Année ».
6. « Kilométrage ».
7. « Carburant ».
8. « Boîte de vitesses ».
9. « Carrosserie ».
10. « État ».
11. « Gouvernorat ».
12. « Ville ».
13. « Téléphone de contact ».
14. « Photo principale » : champ de téléversement facultatif acceptant une image JPEG, PNG ou WebP de 5 Mo maximum.
15. Bouton « Enregistrer ».

PRÉSENTATION :
- Garde la navigation latérale « Voitures » active.
- Place le titre en haut, suivi du formulaire dans une surface principale.
- Structure visuellement les champs en groupes cohérents sans ajouter de champs : identification du véhicule ; détails et caractéristiques ; localisation et contact ; photo.
- Sur ordinateur, une grille de deux colonnes convient aux champs courts. La description occupe toute la largeur. Sur mobile, une seule colonne.
- Affiche unités et contexte sans modifier les noms ni les valeurs : prix en TND, kilométrage en km, cylindrée non demandée et donc ne pas l’ajouter.
- Distingue clairement la zone de photo principale du reste des champs.
- Affiche visuellement les erreurs de validation à côté du champ concerné. N’invente pas de nouveaux messages précis.
- Bouton « Enregistrer » clairement visible à la fin du formulaire.
- Le retour à la liste peut être présenté seulement s’il existe déjà dans la composition fournie ; ne crée pas une nouvelle action métier.

En mode modification, les données existantes remplissent les champs. Ne crée pas d’outil distinct pour supprimer ou gérer une galerie de photos : ce formulaire ne contient qu’un champ de photo principale.

NE PAS AJOUTER :
- Prix réduit, négociation, caractéristiques techniques supplémentaires, plusieurs téléversements, galerie, suppression d’annonce ou formulaire d’état.
- Boutons séparés « Publier », « Enregistrer brouillon » ou « Annuler » si absents de l’interface actuelle.
```

---

## 3. Liste des commandes

**Référence :** `templates/admin/orders.html.twig`  
**Route :** `/admin/commandes`  
**Section active :** Commandes

```text
PAGE : LISTE DES COMMANDES DE L’ADMINISTRATION AUTOVISION

Crée une liste simple des commandes existantes. L’écran n’offre pas de création manuelle de commande.

CONTENU :
- Repère « Administration ».
- Titre « Commandes ».
- Une liste de commandes.
- Pour chaque commande :
  - titre de la voiture, cliquable pour ouvrir le détail de cette commande ;
  - nom complet du client et son adresse e-mail ;
  - date et heure de création ;
  - statut avec le libellé exact : « En attente », « Acceptée » ou « Annulée ».
- Si la commande est « En attente », afficher les deux boutons existants « Accepter » et « Annuler ».
- Si la commande est « Acceptée » ou « Annulée », ne pas montrer ces boutons d’action.
- Si la liste est vide, afficher « Aucune commande reçue. »

ORGANISATION VISUELLE :
- Liste/tableau lisible avec hiérarchie claire entre la voiture, l’acheteur, la date et le statut.
- La commande en attente doit être facile à repérer. Les actions « Accepter » et « Annuler » restent groupées avec la commande correspondante.
- Distingue l’action positive et l’action d’annulation avec la palette existante, sans utiliser uniquement la couleur pour communiquer leur sens.
- Évite les grandes cartes trop hautes : l’administrateur doit pouvoir parcourir plusieurs commandes.

NE PAS AJOUTER :
- Bouton « Créer une commande ».
- Recherche, filtres, pagination, export ou statistiques : ils ne sont pas présents sur cette page actuelle.
- Paiement ou montant payé : AUTOVISION n’a pas de paiement en ligne.
- Boutons pour changer une commande déjà traitée.
```

---

## 4. Détail d’une commande

**Référence :** `templates/admin/order_show.html.twig`  
**Route :** `/admin/commandes/{id}/details`  
**Section active :** Commandes

```text
PAGE : DÉTAIL D’UNE COMMANDE AUTOVISION

Crée un écran de détail sans ajouter de nouvelle action métier.

EN-TÊTE :
- Repère « Administration · Commande #ID ».
- Titre principal : titre de la voiture commandée.

BLOC « CLIENT » :
- Nom complet du client, cliquable vers son écran de détail.
- E-mail cliquable via un lien mailto.
- Téléphone uniquement s’il est renseigné.

BLOC « VOITURE » :
- Image principale si elle existe.
- Nom complet du modèle (marque + modèle), année et ville.
- Prix en TND.
- Disponibilité : « Disponible » si la voiture est publiée, sinon « Vendue ».

 BLOC « COMMANDE » :
- Date et heure de création.
- Statut textuel : « En attente », « Acceptée » ou « Annulée ».

ACTIONS :
- Si le statut est « En attente », afficher les boutons existants « Accepter » et « Annuler ».
- Pour les statuts traités, ne pas afficher ces boutons.
- Lien « Retour aux commandes ».

ORGANISATION VISUELLE :
- Trois panneaux identifiés : Client, Voiture, Commande.
- L’information la plus importante — le statut — doit être visible rapidement.
- Sur ordinateur, les panneaux peuvent être côte à côte si l’espace le permet ; sur mobile, les empiler dans l’ordre Client, Voiture, Commande.
- Garde le lien de navigation entre la commande et le client facile à repérer.

NE PAS AJOUTER :
- Paiement, facture, livraison, modification de commande, suppression ou création d’une commande.
- Coordonnées ou données personnelles absentes des informations disponibles.
```

---

## 5. Liste des clients

**Référence :** `templates/admin/users.html.twig`  
**Route :** `/admin/utilisateurs`  
**Section active :** Clients

```text
PAGE : LISTE DES CLIENTS DE L’ADMINISTRATION AUTOVISION

La page liste les comptes clients uniquement. Les comptes administrateurs ne font pas partie de cette liste.

CONTENU DE CHAQUE CLIENT :
- Nom complet cliquable vers les détails du client.
- Adresse e-mail.
- Date d’inscription.
- Statut du compte : « Actif » ou « Désactivé ».
- Bouton « Désactiver » pour un compte actif ou « Réactiver » pour un compte désactivé.

ÉTAT VIDE :
- Afficher « Aucun client enregistré. »

ORGANISATION VISUELLE :
- Titre « Clients » sous le repère « Administration ».
- Présente les clients sous forme de liste compacte ou tableau responsive.
- Groupe visuellement les informations d’identité, la date d’inscription et le statut.
- Place le bouton d’activation près du client correspondant afin d’éviter toute confusion.
- Le statut reste écrit explicitement, même si un badge de couleur est utilisé.

NE PAS AJOUTER :
- Bouton de création, suppression ou modification de compte.
- Recherche, filtres, pagination ou statistiques, absents de la page existante.
- Actions d’activation sur un administrateur.
```

---

## 6. Détail d’un client

**Référence :** `templates/admin/user_show.html.twig`  
**Route :** `/admin/utilisateurs/{id}/details`  
**Section active :** Clients

```text
PAGE : DÉTAIL D’UN CLIENT AUTOVISION

Cette page sert à consulter les informations d’un client et ses commandes. Elle ne modifie pas le compte.

EN-TÊTE ET INFORMATIONS :
- Repère « Administration · Client ».
- Titre principal : nom complet.
- Panneau « Informations » qui contient :
  - adresse e-mail cliquable pour envoyer un e-mail ;
  - téléphone ou texte « Non renseigné » ;
  - statut « Actif » ou « Désactivé » ;
  - date et heure d’inscription.

SECTION « COMMANDES » :
- Liste des commandes appartenant à ce client.
- Pour chaque commande : titre de la voiture cliquable vers le détail de la commande, date et heure, statut « En attente », « Acceptée » ou « Annulée ».
- Si aucune commande n’existe, afficher « Ce client n’a pas encore de commande. »

NAVIGATION :
- Garder un lien « Retour aux clients ».
- Le titre de voiture mène au détail de la commande, pas à une nouvelle page voiture.

ORGANISATION VISUELLE :
- Panneau de renseignements client distinct de la liste des commandes.
- Les commandes doivent être faciles à parcourir sans ajouter de filtre.
- Sur mobile, les données et commandes s’empilent sans débordement.

NE PAS AJOUTER :
- Modification, désactivation directe, suppression ou création d’utilisateur depuis cette page.
- Bouton pour créer une commande.
- Données non présentes, comme adresse postale ou historique de connexion.
```

---

## 7. Marques et modèles

**Référence :** `templates/admin/brands.html.twig`  
**Route :** `/admin/marques`  
**Section active :** Marques et modèles

```text
PAGE : GESTION DES MARQUES ET MODÈLES AUTOVISION

Cette page présente les marques et leurs modèles. Les éléments ne sont pas supprimés : ils peuvent être activés ou désactivés.

EN-TÊTE :
- Repère « Administration ».
- Titre « Marques et modèles ».
- Texte d’aide existant : « Les marques et modèles proposés dans le catalogue. On ne supprime rien : on désactive. »

AJOUT D’UNE MARQUE :
- Formulaire compact en haut de page.
- Label « Nouvelle marque ».
- Un champ texte limité à 80 caractères.
- Bouton « Ajouter la marque ».

CONTENU DE CHAQUE PANNEAU DE MARQUE :
- Nom de la marque.
- Badge textuel « Active » ou « Désactivée ».
- Bouton d’activation ou désactivation correspondant à l’état.
- Liste des modèles rattachés à la marque.
- Pour chaque modèle : nom, badge « Actif » ou « Désactivé », bouton d’activation ou désactivation.
- Si aucun modèle : texte « Aucun modèle pour cette marque. »
- Formulaire pour ajouter un modèle à cette marque : label « Nouveau modèle », champ texte limité à 80 caractères et bouton « Ajouter le modèle ».

ORGANISATION VISUELLE :
- Utilise un panneau par marque.
- Montre clairement la hiérarchie marque → modèles.
- Les actions de chaque modèle doivent rester visuellement rattachées à sa ligne et à sa marque.
- Les formulaires d’ajout peuvent être compacts et alignés, mais leurs labels restent visibles.
- Prévois les erreurs flash de validation ou de doublon en haut de la page.

NE PAS AJOUTER :
- Suppression ou modification d’une marque ou d’un modèle.
- Recherche, tri, filtre ou import de catalogue.
- Champ supplémentaire comme logo ou description, même si ces données existent éventuellement dans la base.
```

---

## 8. Connexion administrateur

**Référence :** `templates/security/login.html.twig`  
**Route :** `/connexion`  
**État :** administrateur non connecté ; pas de navigation latérale.

```text
PAGE : CONNEXION ADMINISTRATEUR AUTOVISION

Crée uniquement l’écran de connexion. Il ne s’agit pas d’une page de création de compte.

CONTENU EXISTANT :
- Marque ou repère « Administration ».
- Titre « Connexion administrateur ».
- Message d’information temporaire si présent.
- Message d’erreur d’authentification si présent.
- Champ « Adresse e-mail ».
- Champ « Mot de passe ».
- Bouton principal « Se connecter ».

ORGANISATION VISUELLE :
- Pas de navigation latérale et pas de bouton de déconnexion.
- Carte de connexion centrée dans une page sobre, compacte et rassurante.
- L’identité AUTOVISION est visible, sans détourner l’attention du formulaire.
- Les deux champs sont empilés, avec labels visibles et icônes seulement si elles améliorent la compréhension.
- Les erreurs sont affichées clairement près du formulaire, avec une couleur et un texte accessibles.
- Prévois les états visuels : formulaire normal, erreur d’identifiants, message d’information.

NE PAS AJOUTER :
- Inscription, récupération de mot de passe, connexion sociale, option « se souvenir de moi » ou champs supplémentaires.
- Indication ou exemple d’identifiants réels.
```

---

## Contrôle avant d’utiliser une maquette

Avant de reprendre un écran généré dans Stitch, vérifier qu’il :

- conserve tous les champs et boutons déjà présents ;
- n’introduit aucun formulaire, bouton, filtre ou route supplémentaire ;
- garde les quatre entrées de navigation admin sur les pages connectées ;
- conserve les textes d’état vide et les statuts ;
- n’invente pas de création de commande ou de paiement ;
- reste lisible sur ordinateur et mobile ;
- utilise les mêmes choix visuels que les autres pages de l’administration.

Stitch fournit une proposition de conception. L’intégration finale doit préserver les routes Symfony, les formulaires Twig, les jetons CSRF, les erreurs de validation et le comportement actuel des contrôleurs.
