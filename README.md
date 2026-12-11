# AUTOVISION — administration

Application de gestion automobile réservée à l'administrateur, construite avec **Symfony 7.4 LTS**, PHP 8.3+, Doctrine ORM, MySQL 8.0 et Twig. Les comptes clients restent conservés pour l'historique et la création des commandes depuis l'administration.

> Les clients ne se connectent plus et ne peuvent pas créer de compte. Les commandes sont créées et traitées par l'administrateur ; il n'y a pas de paiement en ligne.

## Démarrage

```powershell
composer install
```

Puis créer la base MySQL et renseigner `DATABASE_URL` dans `.env.local` : procédure détaillée dans [`docs/DEVELOPMENT_GUIDELINES.md`](docs/DEVELOPMENT_GUIDELINES.md) §2.

```powershell
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load --env=dev --append -n
php -d upload_max_filesize=12M -d post_max_size=64M -d memory_limit=256M -S 127.0.0.1:8010 -t public
```

Les fixtures sont réservées aux environnements `dev` et `test`. Utiliser `--append` pour ne pas purger les données existantes ; ne jamais lancer les fixtures sur une base de production.

Puis ouvrir http://127.0.0.1:8010/admin. Compte administrateur de développement : `admin@autovision.test`. Le mot de passe de démonstration est défini dans `AppFixtures::DEV_PASSWORD`.

## Documentation

| Document | Contenu |
|---|---|
| [`docs/GUIDE_DE_LECTURE.md`](docs/GUIDE_DE_LECTURE.md) | **Commencer ici** : où retrouver les notions du cours dans le code |
| [`docs/CAHIER_DES_CHARGES.md`](docs/CAHIER_DES_CHARGES.md) | Objectifs, acteurs, exigences, règles métier, direction artistique |
| [`docs/UML.md`](docs/UML.md) | Cas d'utilisation, diagramme de classes et parcours de commande |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Pile, structure du code, sécurité, décisions |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Les 6 tables, contraintes, valeurs de référence |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | État, ce qui a été retiré, ce qui reste à faire |
| [`docs/DEVELOPMENT_GUIDELINES.md`](docs/DEVELOPMENT_GUIDELINES.md) | Conventions, installation, migrations, vérification, sécurité, Git |
