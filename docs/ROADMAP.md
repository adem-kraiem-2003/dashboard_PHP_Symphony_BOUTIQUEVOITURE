# AUTOVISION : feuille de route

Mise à jour : décembre 2026. L'application est simplifiée pour le cours : voitures gérées par l'administrateur et commandes sans paiement.

## 1. État actuel

| Fonction | État |
|---|---|
| Accueil (film au défilement, recherche, annonces à la une, types de carrosserie) | Fait |
| Catalogue avec filtres (marque, modèle, budget, carrosserie, carburant, boîte, état), 5 tris, pagination de 9 | Fait |
| Fiche d'une voiture (photos, caractéristiques, commande, compteur de vues) | Fait |
| Inscription, connexion, déconnexion | Fait |
| Modification du profil | Fait |
| Commande d'une voiture et consultation de ses commandes | Fait |
| Administration : voitures, commandes, utilisateurs, marques et modèles | Fait |
| Données de développement (`AppFixtures`) | Fait |

## 2. Ce qui a été retiré le 24/11/2026

Publication de voitures par les membres, paiement en ligne, comparateur, favoris, messagerie, concessionnaires, signalements, historique de modération, gestion des rôles et mot de passe oublié.

## 3. Ce qui reste à faire

| Sujet | Remarque |
|---|---|
| Pages juridiques (conditions générales, protection des données, mentions légales) | Il faut les textes et les informations de l'entreprise ; elles ne sont plus dans le pied de page en attendant |
| Logo officiel et icône d'onglet | Fichier à fournir ; le nom est écrit en texte dans l'en-tête |
| Photos de démonstration et film de l'accueil | Les fichiers de développement montrent des marques réelles : à remplacer avant la mise en ligne (`public/media/`, ignorés par git) |
| Durée de vie d'une annonce | Décision à prendre avec le porteur du projet |
| Mot de passe oublié, vérification de l'e-mail | Demandent un service d'envoi d'e-mails (non installé) |
| Mise en ligne | Configuration de production, limites d'envoi de PHP (12M / 64M / 256M), stockage des photos |

## 3 bis. Décisions ouvertes

| Décision | Options |
|---|---|
| Taille maximale de la photo voiture (5 Mo) | Formulaire d'administration et `ListingPhotoStorage` |
| Three.js sur l'accueil | Une couche de poussière optionnelle, désactivée sur mobile et en mouvement réduit |
