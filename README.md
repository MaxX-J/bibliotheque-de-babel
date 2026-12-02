# La Bibliothèque de Babel en réseau

Serveur Laravel d'une bibliothèque du réseau Babel : projet fil rouge du BUT MMI 3 (IUT de Béziers).

La bibliothèque contient toutes les pages possibles de 3 200 caractères. Aucune page n'est stockée : le moteur calcule le texte d'une page à partir de son adresse, et l'adresse d'une page à partir d'un texte. La base ne garde que ce que les membres enregistrent (marque-pages, collections, annotations, liens courts…).

Le serveur a trois portes :

| Porte | Préfixe | Pour qui |
| --- | --- | --- |
| API publique (réseau) | `/api/v1` | les autres bibliothèques du réseau |
| API de l'application | `/api/v1/app` | l'application web Angular |
| Back-office | `/admin` | les administrateurs |

Le contrat d'API commun est dans [`docs/openapi.yaml`](docs/openapi.yaml) (v1.1.0). C'est lui qui fait foi.

## Prérequis

- PHP 8.3 ou plus, avec l'extension **`gmp`** (`php -m` doit la lister)
- Composer 2
- SQLite (par défaut) ou MySQL

## Installation

```bash
git clone https://github.com/MaxX-J/bibliotheque-de-babel.git babel
cd babel
composer install
cp .env.example .env
php artisan key:generate
php artisan babel:cle
php artisan babel:verifier
php artisan migrate
php artisan bibliotheque:installer <identifiant> "<nom>" --description="…"
```

`php artisan babel:verifier` doit finir par « Tout est prêt ». L'identifiant est celui de la bibliothèque créée sur l'annuaire ; il ne change jamais.

### Rejoindre le réseau

1. Créer sa bibliothèque sur l'annuaire (https://mrll.fr/babel, connexion Moodle) et copier tout de suite le **secret d'annonce**, affiché une seule fois.
2. Compléter `.env` (jamais dans git) :

   ```dotenv
   APP_URL=https://xxxx.ngrok-free.app      # l'adresse publique du serveur
   BABEL_ANNUAIRE=https://web-mmi2.iutbeziers.fr/~damien.marill/babel
   BABEL_SECRET_ANNONCE=babel_…
   BABEL_JETON_RESEAU=…                     # sans lui, GET /api/v1/textes-bannis reste fermée
   ```

3. Rendre le serveur joignable depuis internet (`ngrok http 8000`), puis s'annoncer :

   ```bash
   php artisan bibliotheque:annoncer
   ```

   La commande affiche les pairs connus, et les avertissements de l'annuaire si notre identité s'écarte du contrat. `--pairs` relit seulement la liste des pairs.
4. Garder trois processus ouverts pendant le développement :

   ```bash
   php artisan serve          # l'API
   php artisan schedule:work  # l'annonce toutes les 5 minutes
   php artisan queue:work     # les tâches de la recherche réseau (une par pair)
   ```

   Pour interroger les pairs en parallèle, lancer plusieurs `queue:work`.
5. Avoir au moins une collection publique, puis lancer le testeur de conformité depuis la page de la bibliothèque sur l'annuaire. La note officielle est calculée sur le commit du tag `r506`.

### La clé du moteur

`php artisan babel:cle` écrit `BABEL_KEY` dans `.env`. Cette clé donne son rangement à la bibliothèque :

- ne jamais la changer après l'ouverture de la bibliothèque (toutes les adresses partagées changeraient de texte) ;
- ne jamais la committer, l'écrire dans le code ou la publier ;
- la sauvegarder en lieu sûr, hors du dépôt.

Seule son empreinte est publiée, avec l'identité de la bibliothèque.

## Le back-office

Le back-office Filament est sur `/admin`, réservé aux administrateurs dont le compte n'est pas suspendu. Le premier administrateur se crée hors interface (le mot de passe est demandé sans écho) :

```bash
php artisan bibliotheque:admin <email> --pseudo=<pseudo>
```

La même commande promeut un compte existant. Ensuite, depuis le back-office :

| Page | Stories |
| --- | --- |
| Tableau de bord : comptes, membres actifs, pages lues, recherches, signalements, pairs ; pages les plus partagées | A11 |
| Comptes : filtrer, suspendre, rétablir, supprimer, promouvoir administrateur | A1, A2, A3 |
| Signalements : masquer ou rétablir le contenu publié, rejeter le signalement | A4 |
| Textes bannis : déclarer, lever, appliquer ou rejeter ceux relevés chez les pairs | A5, A6, A7 |
| Réseau : état des pairs, clés changées, annonce à l'annuaire | A9 |
| Réglages : nom, description, inscriptions, quota de l'API publique | A8, A10 |

Tâches planifiées (`php artisan schedule:work`) : annonce à l'annuaire toutes les 5 minutes, relevé des textes bannis des pairs toutes les 15 minutes, revérification des pages publiées toutes les heures.

## Lancer le serveur

```bash
php artisan serve
```

## Tests et style

```bash
php artisan test
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
```

La CI GitHub Actions lance les trois à chaque push et à chaque pull request : style (Pint), analyse statique (PHPStan niveau 7 avec Larastan) et tests. Les tests de l'API vérifient chaque réponse contre les schémas de `docs/openapi.yaml`, sans aucun appel HTTP réel (`Http::preventStrayRequests`).

## Organisation du code

| Où | Rôle |
| --- | --- |
| `app/Http/Requests` | une FormRequest par écriture : règles et messages de validation, et `authorize()` pour le contenu d'un membre |
| `app/Http/Resources` | une API Resource par objet du contrat (sans enveloppe `data`) |
| `app/Policies` | droits sur le contenu d'un membre : un autre membre reçoit 404, comme pour un identifiant inconnu |
| `app/Bibliotheque` | normalisation (F3), validation d'adresse (F5), hasard (F7), recherche |
| `app/Reseau` | client des autres bibliothèques (réponses vérifiées contre le contrat), annuaire, recherche réseau |
| `app/Moderation` | textes bannis et signalements |
| `app/Migration` | export et import d'un compte, conversion des adresses importées |
| `app/Filament` | back-office (A1 à A11), réservé par la Gate `administrer` |

Le moteur est un service du conteneur (singleton déclaré par son paquet) : les contrôleurs le reçoivent par injection. Hors production, `Model::preventLazyLoading()` fait échouer toute relation chargée en boucle sans `with()`.

## Fonctions du moteur

| N° | Fonction | Où |
| --- | --- | --- |
| F1 | `lire(adresse)` | moteur fourni |
| F2 | `chercher(texte, mode)` | moteur fourni |
| F3 | `normaliser(texte)` | serveur |
| F4 | `localiser(texte, page)` | application web |
| F5 | `valider(adresse)` | serveur |
| F6 | `voisine(adresse, sens, niveau)` | application web |
| F7 | `auHasard()` | serveur |
| F8 | `empreinte()` | moteur fourni |

Le moteur est le paquet [`but-mmi-beziers/babel-moteur`](https://packagist.org/packages/but-mmi-beziers/babel-moteur).
