# TanaBus

Application web pour trouver son chemin en bus à Antananarivo. On choisit un départ et une arrivée (un arrêt, un quartier, sa position ou un point sur la carte) et le site propose des itinéraires, avec les correspondances éventuelles, affichés sur une carte.

Le projet tourne en local avec XAMPP. Il n'est pas prévu pour être mis en ligne tel quel.

## Ce que fait le site

- recherche d'itinéraire avec suggestions pendant la saisie, détail du trajet étape par étape, tracé sur la carte et lien à partager
- liste des lignes, groupées par exploitant, avec le tracé et les arrêts de chaque ligne dans l'ordre
- stations proches d'une position
- comptes utilisateurs : favoris, trajets récents, modification du profil et du mot de passe
- 9 thèmes d'affichage, réglables dans les paramètres

## Technologies

- PHP 8 (PDO, sans framework) et MySQL
- HTML, CSS et JavaScript sans bibliothèque, séparés en fichiers distincts
- Leaflet pour la carte, fond de carte OpenStreetMap
- polices Lexend et Source Sans 3, hébergées dans le projet

## Installation avec XAMPP

1. Copier le dossier `tanabus` dans `C:\xampp\htdocs\`.
2. Démarrer Apache et MySQL depuis le panneau XAMPP.
3. Dans phpMyAdmin, importer `database/database.sql`. Cela crée la base `tanabus`.
4. Vérifier l'API : `http://localhost/tanabus/public/api/health` doit répondre `{"data":{"status":"ok"}}`.
5. Ouvrir le site : `http://localhost/tanabus/public/`.

Si MySQL a un mot de passe pour `root`, copier `config/config.local.example.php` en `config/config.local.php` et y mettre le mot de passe. Ce fichier est ignoré par Git.

Le fond de carte est chargé depuis internet. Sans connexion, la carte reste grise mais le reste du site fonctionne.

Pour essayer le site sur un téléphone, ouvrir `http://<adresse IP du PC>/tanabus/public/` sur le même réseau Wi-Fi. Les navigateurs bloquent la géolocalisation en HTTP (sauf sur `localhost`), donc le bouton « Ma position » ne marchera pas dans ce cas.

## Organisation du dépôt

```
config/      réglages (base de données, paramètres du calcul d'itinéraires)
database/    database.sql, données sources, rapport de qualité des données
public/      pages du site, css/, js/, vendor/ et api/ (point d'entrée de l'API)
src/         code PHP : routeur, contrôleurs, accès aux données, calcul d'itinéraires
tests/       tests PHP
tools/       scripts Python qui génèrent la base et les thèmes
```

Seul le dossier `public/` est accessible depuis le navigateur.

Pages : `index.html` (itinéraire), `lignes.html`, `ligne.html?id=`, `proche.html`, `favoris.html`, `compte.html`, `parametres.html`.

## API

Les réponses sont en JSON : `{"data": ...}` ou `{"error": {...}}`. Les requêtes qui modifient des données (POST, PATCH, DELETE) doivent envoyer l'en-tête `X-CSRF-Token`, dont la valeur vient de `/api/auth/csrf`.

| Méthode | Chemin | Description |
|---|---|---|
| GET | `/api/stats` | nombre de stations, d'arrêts et de lignes |
| GET | `/api/stations?q=&limit=` | recherche de stations |
| GET | `/api/stations/nearby?lat=&lon=&radius=` | stations proches d'une position |
| GET | `/api/stations/{id}` | une station et ses lignes |
| GET | `/api/lines?q=` | liste des lignes (chaque sens est une ligne) |
| GET | `/api/lines/{id}` | arrêts ordonnés et tracé d'une ligne |
| GET | `/api/itinerary?from=&to=` | itinéraires entre deux stations ; `from_lat`, `from_lon`, `to_lat`, `to_lon` pour une position ; `max_rides` de 1 à 4 |
| GET | `/api/auth/csrf`, `/api/auth/me` | jeton CSRF, utilisateur connecté |
| POST | `/api/auth/register`, `/api/auth/login`, `/api/auth/logout` | inscription, connexion, déconnexion |
| PATCH | `/api/auth/profile` | nom et email (le changement d'email demande `current_password`) |
| POST | `/api/auth/password` | `current_password` et `new_password` |
| DELETE | `/api/auth/account` | suppression du compte (`password`) |
| GET, POST, DELETE | `/api/favorites`, `/api/favorites/{id}` | favoris |
| GET, DELETE | `/api/recent`, `/api/recent/{id}` | trajets récents, enregistrés à chaque recherche d'un utilisateur connecté |

## Calcul des itinéraires

Les trajets directs sont listés pour chaque ligne qui relie les deux stations. Pour les correspondances, le calcul procède par tours : au tour *k*, on cherche le meilleur trajet avec au plus *k* bus. Une correspondance se fait au même arrêt ou à pied entre stations distantes de moins de 300 m.

Il n'y a pas d'horaires dans les données. Les durées sont des estimations : 14 km/h en moyenne, 20 secondes par arrêt, 5 minutes d'attente avant chaque bus, marche à 4,5 km/h. Ces valeurs se changent dans `config/config.php`.

## Données

Les lignes et les arrêts viennent d'OpenStreetMap, ce qui les rend incomplets : certaines lignes n'ont pas leurs deux sens, quelques arrêts n'ont pas de nom, et le réseau n'est pas entièrement relié.

`python3 tools/build_database.py` lit `database/source/antananarivo_bus.sql` et produit `database/database.sql`. Il reconstitue l'ordre des arrêts, qui n'est pas fourni dans la source, et regroupe les arrêts proches en stations. Il écrit aussi `database/data_report.txt`, qui liste les anomalies à corriger (lignes avec un trou de plus de 2 km, sens manquants, stations sans nom, etc.).

## Thèmes

Les thèmes sont définis dans `tools/build_themes.py`. Le script génère `public/css/themes.css`, `public/js/themes-data.js` et `public/js/theme-init.js`, et vérifie le contraste des couleurs (niveau AA des WCAG). Après une modification : `python3 tools/build_themes.py`.

## Tests

```
php tests/planner_test.php
php -S localhost:8000 -t public tests/router.php
php tests/api_test.php http://localhost:8000/api
```

Le deuxième est à lancer dans un terminal séparé avant le troisième. Les variables d'environnement `TANABUS_DB_USER` et `TANABUS_DB_PASS` permettent de choisir le compte MySQL utilisé par les tests.

## Crédits

- données cartographiques : © contributeurs OpenStreetMap, licence ODbL (https://www.openstreetmap.org/copyright)
- Leaflet 1.9.4, licence BSD-2 (`public/vendor/leaflet/LICENSE`)
- Lexend et Source Sans 3, licence SIL OFL (`public/vendor/fonts/`)
