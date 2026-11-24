# AUTOVISION

Marketplace automobile Dark Premium pour la Tunisie (TND, français), construite en monolithe **Symfony 7.4 LTS** : PHP 8.3+, Doctrine ORM, MySQL 8.0, Twig, PHPUnit.

> **État** (23/11/2026) : Phase 1 (modèle de données) terminée ; le site fonctionne de bout en bout avec ses **vraies données** : page d'accueil immersive, catalogue avec filtres, fiche d'annonce, comptes (inscription, connexion, profil, mot de passe, désactivation), **publication et modification d'annonces avec photos**, « Mes annonces », **favoris**, **comparateur**, **messagerie** acheteur-vendeur, **annuaire et espace des concessionnaires**, **administration** (modération, toutes les annonces, signalements avec note, comptes et rôles, marques et modèles), signalement d'une annonce, **logo des concessionnaires** et référencement de base (`robots.txt`, `sitemap.xml`, adresse canonique, Open Graph). Il n'y a plus de données d'exemple. **Pas encore** : mot de passe oublié et vérification d'e-mail (reportés : aucun e-mail n'est envoyé), textes juridiques, logo officiel, vrais médias du film. 539 tests. Voir [`docs/ROADMAP.md`](docs/ROADMAP.md) §3 quinquies à octies.

## Démarrage

```powershell
composer install
```

Puis créer la base MySQL et renseigner `DATABASE_URL` dans `.env.local` **et** `.env.test.local` : procédure détaillée dans [`docs/DEVELOPMENT_GUIDELINES.md`](docs/DEVELOPMENT_GUIDELINES.md) §2.

```powershell
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
php bin/phpunit --testsuite unit
php bin/phpunit
```

## Documentation

| Document | Contenu |
|---|---|
| [`docs/GUIDE_DE_LECTURE.md`](docs/GUIDE_DE_LECTURE.md) | **Commencer ici** : où retrouver les notions du cours dans le code, style de code à suivre |
| [`docs/CAHIER_DES_CHARGES.md`](docs/CAHIER_DES_CHARGES.md) | Objectifs, acteurs, exigences, règles métier, storyboard de la homepage |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Stack, couches, sécurité, décisions techniques (ADR) |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Tables, contraintes, clés étrangères, énumérations |
| [`docs/UML.md`](docs/UML.md) | Diagrammes de classes, états, séquences, cas d'utilisation |
| [`docs/STORYBOARD_PROMPTS.md`](docs/STORYBOARD_PROMPTS.md) | Storyboard de la vidéo hero, prompts de génération (image et vidéo), export, chorégraphie GSAP |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Phases, dépendances, critères de validation, état d'avancement |
| [`docs/DEVELOPMENT_GUIDELINES.md`](docs/DEVELOPMENT_GUIDELINES.md) | Conventions, installation, migrations, tests, checklist sécurité |
