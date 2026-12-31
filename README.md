# Home Made

**Projet académique en cours de développement · 2026–2027**

Home Made est une place de marché locale conçue dans le cadre d’un bachelier en informatique, orientation développement d’applications. Elle permet de découvrir des objets artisanaux et des repas faits maison, de proposer un prix, puis de commander et consulter les conditions de retrait sur rendez-vous.

## Fonctionnalités réalisées

- Catalogue public de créations et de repas, avec recherche, filtres par type et zone, et pagination (les annonces vendues ou épuisées disparaissent automatiquement du catalogue public).
- Fiches avec photo, prix, disponibilité et informations publiques de retrait. L’adresse exacte est exclue des réponses publiques et n’apparaît qu’après confirmation d’achat.
- Inscription, connexion et déconnexion, avec session Laravel et protection CSRF. Le profil permet de renseigner un prénom, un nom et une commune facultative.
- Publication et modification d’objets et de repas avec photo, commune et créneau de retrait. Une offre de repas indique aussi les portions et la limite d’achat.
- Espace **Mes annonces** réservé au vendeur, avec modification et suppression soumises aux règles de propriété et de commande.
- Parcours complet d’achat et de négociation : commande d’objet unique, commande de portions de repas avec contrôle transactionnel du stock, propositions de prix (envoyer, accepter, refuser, commander au prix accepté), **Mes achats** et **Mes ventes** en cartes produit avec historique des propositions.
- Interface adaptative pour ordinateur et mobile, avec menu de navigation mobile.

## Technologies et architecture

| Dossier | Rôle | Technologies |
| --- | --- | --- |
| `frontend/` | Interface et appels aux API | React, JavaScript, Vite, CSS, Nginx |
| `backend/catalogue/` | Service Catalogue, comptes et API REST | PHP 8.3+, Laravel 13, Eloquent |
| `backend/commandes/` | Service Commandes et propositions de prix | PHP 8.3+, Laravel 13, Eloquent |
| `backend/catalogue/database/` | Schéma initial, migrations Catalogue et données de démonstration | MySQL, SQL |

En local, React appelle les routes `/api/v1` via le proxy Vite. Laravel valide les requêtes, lit ou écrit dans MySQL et renvoie du JSON. Les photos sont stockées sur le disque public Laravel. MySQL en conserve le chemin.

## Compétences mises en pratique

- **Conception UML et modélisation des données** avec un diagramme de classes, un diagramme entité-association et des diagrammes de séquence.
- **Développement frontend et backend** avec des composants React réutilisables, des formulaires, des contrôleurs Laravel et des tests de parcours.
- **API et bases de données** avec des routes REST, une authentification par session, des migrations, des relations et des transactions.
- **Git et organisation inspirée d’Agile/Scrum** avec le suivi des changements dans Git, la priorisation des fonctionnalités restantes et une progression par incréments.

## Démarrage avec Docker

Prérequis : Docker Desktop en cours d’exécution.

1. Préparer les fichiers d’environnement locaux (ignorés par Git) :
   - Copier `.env.example` vers `.env` à la racine du projet et définir les identifiants MySQL (`MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`).
   - Copier `backend/catalogue/.env.example` vers `backend/catalogue/.env` et `backend/commandes/.env.example` vers `backend/commandes/.env`, définir `DB_HOST=db` avec les mêmes identifiants MySQL et un `INTERNAL_API_TOKEN` partagé.
2. Démarrer l’ensemble des conteneurs depuis la racine du projet :

```bash
docker compose up -d --build
```

3. Lors d’une première installation (base vide), lancer les clés, migrations et données de démonstration :

```bash
docker compose exec catalogue php artisan key:generate
docker compose exec commandes php artisan key:generate
docker compose exec catalogue php artisan migrate
docker compose exec commandes php artisan migrate
docker compose exec catalogue php artisan db:seed
```

Adresses locales Docker :
- Application React (via Nginx) : http://localhost:5173
- Service Catalogue (Laravel) : http://localhost:8000
- Service Commandes (Laravel) : http://localhost:8001
- phpMyAdmin : http://localhost:8080

Commandes utiles : `docker compose ps` (état), `docker compose stop` (arrêt sans perte de données), `docker compose up -d` (redémarrage). Ne pas utiliser `docker compose down -v`, qui supprime les volumes MySQL et les photos.

## Installation locale (sans Docker)

Prérequis : PHP 8.3 ou plus avec les extensions du projet, dont PDO MySQL, Fileinfo et GD, ainsi que Composer, Node.js 22.12 ou plus, npm et MySQL en cours d’exécution. L’extension PDO SQLite est utilisée par les tests.

```bash
git clone https://github.com/youba-a/Home-made.git
cd Home-made/backend/catalogue
composer install
```

Copier `.env.example` vers `.env` (`cp .env.example .env` ou `Copy-Item .env.example .env` dans PowerShell). Créer une base MySQL vide, par exemple `home_made_db`, puis renseigner les paramètres `DB_*` dans le fichier local. Définir `APP_URL=http://127.0.0.1:8000` pour les liens vers les photos.

```bash
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

Le seeder charge les communes et les exemples de catalogue. Dans un deuxième terminal, depuis la racine du projet :

```bash
cd frontend
npm ci
npm run dev
```

Ouvrir [Home Made en local](http://127.0.0.1:5173). Les détails du démarrage sous Windows sont dans [ENVIRONNEMENT.md](ENVIRONNEMENT.md).

## Vérifications

- Depuis `backend/catalogue/` et `backend/commandes/`, exécuter `php artisan test`. Les tests utilisent SQLite en mémoire et couvrent notamment les comptes, le catalogue, les réservations de stock, les achats et les propositions de prix.
- Depuis `frontend/`, exécuter `npm run lint`, `npm test -- --run` et `npm run build`.
- [GitHub Actions](https://github.com/youba-a/Home-made/actions) exécute automatiquement les tests des 3 composants (`catalogue`, `commandes`, `frontend`) et publie les 3 images Docker versionnées sur `ghcr.io`.

## Déploiement en ligne

- Site accessible en HTTPS : https://home-made-frontend-0-2-0.onrender.com
- Les trois images (`home-made-catalogue`, `home-made-commandes`, `home-made-frontend`) sont publiées sur GitHub Container Registry (`ghcr.io`) via `.github/workflows/docker-publish.yml`.
