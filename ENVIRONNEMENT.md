# Home Made : lancer et comprendre le projet

## Démarrer avec Docker (recommandé)

Une fois Docker Desktop démarré, depuis la racine du projet :

```sh
docker compose up -d
```

Services démarrés :
- `frontend` (Nginx + build React) : http://localhost:5173 — relaie `/api/v1/commandes*` et `/api/v1/propositions*` vers `commandes`, et le reste de `/api/` et `/storage/` vers `catalogue`.
- `catalogue` (Apache + PHP 8.3 + Laravel) : http://localhost:8000.
- `commandes` (Apache + PHP 8.3 + Laravel) : http://localhost:8001.
- `db` (MySQL 8.0) : port `3306`, données conservées dans le volume `db_data`.
- `phpmyadmin` : http://localhost:8080, connecté au service `db`.

Première installation sur un nouveau poste :
1. Copier `.env.example` vers `.env` à la racine et renseigner les mots de passe MySQL.
2. Copier `backend/catalogue/.env.example` vers `backend/catalogue/.env` et `backend/commandes/.env.example` vers `backend/commandes/.env` avec `DB_HOST=db`, les mêmes identifiants MySQL et un `INTERNAL_API_TOKEN` commun.
3. Lancer `docker compose up -d --build`, puis `key:generate`, `migrate` (sur `catalogue` et `commandes`) et `db:seed` (sur `catalogue`).

Pour arrêter sans perdre la base ni les photos : `docker compose stop` (ne jamais lancer `docker compose down -v`). Après modification du code React ou Laravel, reconstruire avec `docker compose up -d --build`.

## Démarrer sur macOS (sans Docker)

Une fois MySQL démarré, ouvre un terminal à la racine du projet et lance :

```sh
node outils/demarrer.mjs
```

Ouvre ensuite http://127.0.0.1:5173/. Garde le terminal ouvert et utilise
`Ctrl+C` pour arrêter les serveurs. Sur Mac, le lanceur utilise le PHP du
terminal. Tu peux choisir un autre exécutable avec `PHP_BINARY`.

Pour une nouvelle installation, exécute `npm ci` dans `frontend` et
`composer install` dans `backend`. Dans `backend`, copie `.env.example`
vers `.env` si ce fichier n’existe pas, puis lance `php artisan key:generate`.
Crée la base MySQL `home_made_db`, renseigne les identifiants locaux dans
`.env` et suis les étapes de la section Base de données.

## Démarrer sur Windows

1. Démarrer MySQL dans WampServer (port 3306).
2. Ouvrir un terminal dans le dossier `home made`.
3. Démarrer Laravel et React avec le lanceur du projet :

```powershell
node outils/demarrer.mjs
```

4. Ouvrir http://127.0.0.1:5173/ et garder le terminal ouvert.
5. `Ctrl+C` arrête les serveurs démarrés dans ce terminal. Pour activer le dossier temporaire des photos, arrêter d’abord tout ancien `php artisan serve` qui occupe le port 8000.

PHP 8.3.36 est installé dans `C:\php83`, placé avant XAMPP dans le PATH Windows. Il charge automatiquement `C:\php83\php.ini`, qui active notamment MySQL et les extensions nécessaires à Laravel. Le script d'activation n'est donc plus nécessaire pour les commandes PHP habituelles.

Après une modification du PATH Windows, fermer complètement puis rouvrir VS Code et les autres applications de terminal pour qu'elles récupèrent les nouveaux réglages. Vérifier dans un nouveau terminal :

```powershell
where.exe php
php -v
php --ini
```

Le site React utilise le port 5173 ; Laravel fournit l’API et les photos sur le port 8000. Wamp fournit MySQL ; Apache n’est pas nécessaire pour ces deux serveurs de développement.

Sur Windows, le lanceur utilise `.local/php/php.ini` si ce fichier existe. Sur les deux systèmes, il réserve `backend/storage/app/private/uploads-tmp` aux fichiers envoyés et conserve les serveurs qui occupent déjà les ports 8000 ou 5173.

## Organisation actuelle

- `frontend/` : interface React, cartes, fiches, espace personnel, achats et ventes.
- `backend/catalogue/` : premier service Laravel, Catalogue et comptes.
- `backend/commandes/` : deuxième service Laravel, Commandes et propositions de prix.
- `outils/` : activation de PHP et démarrage local.
- `.local/php/` : configuration PHP utilisée par les scripts facultatifs.

Une seule base MySQL est utilisée (`home_made_db`), avec deux tables de suivi de migrations distinctes (`migrations` pour Catalogue et `migrations_commandes` pour Commandes) et aucun lien SQL entre les tables des deux services : ils communiquent par HTTP.

## Base de données

La connexion est définie dans `backend/catalogue/.env` et `backend/commandes/.env` :

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=home_made_db
DB_USERNAME=root
DB_PASSWORD=
```

`backend/catalogue/config/database.php` et `backend/commandes/config/database.php` lisent ces valeurs. Les dates sont enregistrées en UTC et affichées en heure belge.

- `backend/catalogue/database/home_made.sql` : structure initiale lue par la première migration. Pour une base à jour, exécuter `php artisan migrate` avant de charger les données de démonstration.
- `backend/catalogue/database/migrations/2026_11_12_143135_prepare_home_made_database.php` : installation des tables manquantes et adaptation de l’ancienne structure.
- `backend/commandes/database/migrations/` : migrations des tables `propositions_prix` et `commandes` (suivies dans `migrations_commandes`).
- `backend/catalogue/database/donnees_demo.sql` : exemples avec photos ; réexécutable sans dupliquer les annonces.
- `backend/catalogue/database/seeders/DatabaseSeeder.php` : permet de charger ces mêmes exemples avec `php artisan db:seed`.

Les dix tables métier sont réparties ainsi :

| Service responsable | Tables |
| --- | --- |
| Catalogue | `users`, `zones`, `communes`, `lieux_retrait`, `annonces`, `repas`, `offres_repas`, `operations_disponibilite` |
| Commandes | `propositions_prix`, `commandes` |

Les tables techniques `migrations` (Catalogue) et `migrations_commandes` (Commandes) mémorisent les migrations exécutées. Aucun lien SQL entre les deux services métier : leurs API communiquent par HTTP.

Pour une installation vide, après avoir créé la base et renseigné `.env`, depuis `backend/catalogue` (puis `migrate` dans `backend/commandes`) :

```powershell
php artisan migrate
php artisan db:seed
php artisan storage:link
```

Pour l’installation actuelle, tout cela est déjà préparé. Ne pas utiliser `migrate:fresh` : cette commande supprime les tables. La migration d’adaptation ne propose pas de retour arrière destructeur.

Les exemples contiennent 18 annonces, dont 10 objets et 8 repas, et trois vendeurs fictifs. Le seeder charge 30 localités dans huit zones. Chaque objet possède un lieu et un créneau de retrait. Pour un repas, l’offre active indique les horaires, les portions et la limite d’achat.

## Photos

Les fichiers se trouvent dans `backend/catalogue/storage/app/public/produits/`. Le champ `annonces.image` conserve leur chemin, par exemple `/storage/produits/demo-bougie.jpg`. Le lien `backend/catalogue/public/storage` les rend accessibles ; il pointe vers les mêmes fichiers et ne les duplique pas.

La publication permet d’envoyer une photo pour un objet ou un repas. En modification, le formulaire permet de conserver la photo actuelle ou de la remplacer.

## Parcours d’un produit à l’écran

1. `frontend/src/App.jsx` charge la liste et mémorise les filtres.
2. `frontend/src/api/annonces.js` envoie une demande avec `fetch`.
3. `backend/catalogue/routes/api.php` associe l’adresse au contrôleur.
4. `backend/catalogue/app/Http/Controllers/Api/V1/AnnonceController.php` utilise le modèle `Annonce` pour lire MySQL.
5. Les ressources de `backend/catalogue/app/Http/Resources/` choisissent les données publiques à renvoyer.
6. `ProductCard.jsx` affiche les cartes ; `ProductDialog.jsx` demande le détail réel à l’API.

Adresses de lecture :

- `/api/v1/annonces` : liste, 12 annonces par page.
- `/api/v1/annonces?type=REPAS&q=tarte&zone_id=1` : filtres appliqués avant la pagination.
- `/api/v1/annonces/3` : détail d’une annonce.
- `/api/v1/zones` : zones disponibles.

L’adresse exacte de retrait et les données privées du vendeur sont exclues de l’API publique, même pour un visiteur connecté.

## Comptes

Le bouton « Se connecter » ouvre `frontend/src/components/AccountDialog.jsx` : inscription, connexion, consultation du compte et déconnexion. `frontend/src/api/auth.js` communique avec `AuthController.php` via `/api/v1/auth/`.

Laravel utilise un cookie de session, hache les mots de passe et vérifie les données. Le formulaire récupère un jeton CSRF pour les requêtes qui modifient les données. Pour essayer le parcours vendeur, crée un compte de test depuis l’interface. Les comptes fournis avec les exemples sont destinés au développement local.

## Vérifier et modifier

```powershell
# Dans frontend
npm.cmd run lint
npm.cmd run format:check
npm.cmd run build
```

```powershell
# Dans backend/catalogue puis backend/commandes
php artisan test --compact
```

Les tests automatisés utilisent SQLite en mémoire, sans modifier MySQL. Les sources lisibles sont dans `frontend/src/` : `dist/` est une compilation générée. Le PHP utilise quatre espaces, le frontend deux espaces.

## Suite du travail

La prochaine étape est le service Laravel Commandes. Il devra gérer l’achat simulé, les propositions de prix, les vérifications de stock avec Catalogue et les historiques d’achats et de ventes. La conteneurisation Docker et le déploiement restent à préparer.
