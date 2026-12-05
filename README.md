# EventFlow_MERIMI

Projet EventFlow : billetterie associative.

Les membres d'une association s'inscrivent aux événements, paient en ligne (Stripe en mode test) et reçoivent par
mail un billet PDF avec QR code. À l'entrée, les bénévoles contrôlent les billets avec leur téléphone.
Projet réalisé dans le cadre du module **Développement intégré** (BUT 3).

## Socle de départ et réalisations

**Socle fourni par le module** : une API Symfony avec les événements et les comptes, l'authentification JWT, un front
Angular (connexion et liste des événements), l'environnement Docker Compose, une première CI et un mail de test
envoyé via RabbitMQ.

**Réalisé dans ce projet** :

| Fonctionnalité | Contenu |
|---|---|
| Inscription et jauge | s'inscrire, annuler, places restantes, aucune surréservation même en cas d'inscriptions simultanées |
| Paiement en ligne | Stripe Checkout, webhook signé et traité une seule fois, libération des paiements abandonnés |
| Billet par mail | PDF et QR code générés en arrière-plan, reprises en cas de panne |
| Contrôle des billets (bonus) | application installable, lecture par la caméra, un billet n'est validé qu'une fois |
| Tests de bout en bout (bonus) | Playwright : connexion, inscription, paiement de test, réception du billet |
| Apparence | thème rose et beige crème, nouvelles polices |

## Technologies

| Brique | Techno | URL en local |
|---|---|---|
| Front | Angular 22 | http://localhost:4200 |
| API et documentation OpenAPI | Symfony 7.4 LTS + API Platform 5 | http://localhost:8000/api/docs |
| Base de données | PostgreSQL 16 | `localhost:5432` (eventflow / eventflow) |
| File de messages | RabbitMQ 4 | http://localhost:15672 (guest / guest) |
| Boîte mail de développement | Mailpit | http://localhost:8025 |
| Paiement | Stripe (mode test) | |
| Application de contrôle installable | PWA servie par Caddy (profil `mobile`) | http://localhost:8080 |

## Démarrage

Prérequis : **Git** et **Docker Desktop** (ou Docker Engine + Compose v2). Ni PHP, ni Node, ni PostgreSQL à installer.

```bash
git clone https://github.com/merimia/EventFlow_MERIMI.git
cd EventFlow_MERIMI
docker compose up
```

Le premier lancement prend 3 à 5 minutes. C'est prêt quand http://localhost:4200 affiche la page de connexion.
À chaque démarrage, le conteneur `api` installe les dépendances, génère les clés JWT, applique les migrations et
crée les données de démonstration. Sans clé Stripe, tout fonctionne sauf le paiement, qui affiche un message
d'indisponibilité.

| Compte de démonstration | Rôle | Mot de passe |
|---|---|---|
| `user@eventflow.test` | membre | `useruseruser` |
| `admin@eventflow.test` | administration | `adminadminadmin` |
| `scanner@eventflow.test` | contrôle des billets | `scannerscannerscanner` |

Port déjà utilisé : copier `.env.example` en `.env` et changer le port concerné.
Sous Windows, activer le backend **WSL 2** de Docker Desktop et récupérer le projet avec `git clone` (pas en ZIP).

### Configurer le paiement Stripe

Clés de **test** uniquement (une clé « live » est refusée). Les fichiers ci-dessous sont ignorés par Git.

1. `api/.env.local` : `STRIPE_SECRET_KEY=sk_test_...`
2. `.env` à la racine : `STRIPE_API_KEY=sk_test_...`
3. `docker compose --profile stripe up -d stripe`, puis `docker compose logs stripe`
4. `api/.env.local` : `STRIPE_WEBHOOK_SECRET=whsec_...` (affiché à l'étape 3)

Carte de test : `4242 4242 4242 4242`, date future, code à 3 chiffres.

### Raccourcis make

Le [Makefile](Makefile) fourni par le module regroupe les commandes courantes. `make` affiche la liste.

| Commande | Effet |
|---|---|
| `make up` | démarre la stack et attend qu'elle soit prête |
| `make down` | arrête les conteneurs, les données sont conservées |
| `make test` | tests de l'API et du front |
| `make lint` | vérifications de style et de configuration |
| `make ci` | `lint` puis `test` |
| `make reset` | ⚠ supprime la base et les dépendances, puis redémarre |

`make` est présent sous Linux et macOS. Sous Windows, l'utiliser depuis WSL (Git Bash ne le fournit pas toujours).

## Architecture

```mermaid
flowchart LR
    B[Navigateur] -->|:4200| F[front<br/>Angular]
    F -->|proxy /api| A[api<br/>Symfony + API Platform]
    A --> DB[(database<br/>PostgreSQL)]
    A -->|dépose des messages| Q[[rabbitmq]]
    Q --> W[worker]
    W -->|mail avec billet| M[mailpit]
    W --> DB
    T[scheduler<br/>chaque minute] --> DB
    T --> Q
    A <-->|sessions de paiement| S[Stripe]
    S -.->|webhook, relayé par<br/>le service stripe| A
```

- **front** : le serveur Angular relaie `/api/*` vers l'API.
- **api** : FrankenPHP (serveur web et PHP dans un seul conteneur).
- **worker** : génère les billets et envoie les mails ; il redémarre seul s'il plante.
- **scheduler** : libère les paiements abandonnés et redépose les billets restés en attente.
- **Authentification** : `POST /api/login` renvoie un JWT, ajouté par le front à chaque appel.

```
api/src/
  Entity/ Enum/ Repository/   données : événements, inscriptions, billets
  Registration/               règles d'inscription
  Payment/                    Stripe et webhook
  Ticket/ Message*/           billet PDF et traitement en arrière-plan
  State/ Dto/ Doctrine/       raccordement à API Platform
  Controller/ Command/        webhook, téléchargement, contrôle, commandes
front/src/app/                core, login, events, control
e2e/                          tests de bout en bout
compose.yaml                  tous les services
.github/workflows/ci.yml      pipeline CI
```

## Fonctionnement et choix techniques

### Inscription et jauge

| Route | Rôle |
|---|---|
| `POST /api/registrations` `{"eventId": 3}` | s'inscrire |
| `GET /api/registrations` | **mes** inscriptions |
| `DELETE /api/registrations/{id}` | annuler (la ligne passe à `cancelled`) |
| `GET /api/events` | expose `remainingPlaces` et `myRegistrationStatus` |

**Concurrence** (`RegistrationService::register`), quand A et B visent la dernière place :

1. A ouvre une transaction et verrouille l'événement (`SELECT ... FOR UPDATE`).
2. B demande le même verrou et **attend**.
3. A compte les inscriptions actives, insère la sienne et valide : le verrou tombe.
4. B obtient le verrou, recompte (la ligne de A est visible), constate « complet » : réponse 409.

Une contrainte unique `(user_id, event_id)` interdit les doublons en base. Les places restantes sont **calculées**
plutôt que stockées : aucun compteur à désynchroniser, au prix d'une requête de plus à la lecture.

### Paiement

Inscription `pending_payment` → page de paiement Stripe → webhook `POST /api/webhooks/stripe` → inscription `paid`
→ génération du billet.

- **Le webhook fait foi** : n'importe qui peut ouvrir l'adresse de succès. La signature prouve que l'appel vient de Stripe.
- **Idempotence** : l'identifiant de chaque événement traité est une clé primaire, écrite dans la même transaction
  que ses effets.
- **La session doit correspondre** : le poste et la CI peuvent partager un compte Stripe de test et recevoir les
  webhooks l'un de l'autre. Un paiement dont la session n'est pas celle de l'inscription est ignoré.
- **Délai de 31 minutes** (Stripe en impose au moins 30), puis la place est libérée.
- Une attente de paiement annulée ferme d'abord la session Stripe. Une inscription **payée** ne s'annule pas en ligne.

### Billet PDF et QR code

Le billet (identifiant aléatoire UUID v4) est créé **dans la même transaction** que la confirmation. Ensuite un
message part dans RabbitMQ ; le worker génère le PDF et l'envoie par mail.

### Contrôle des billets

- Page « Contrôle » réservée à `ROLE_SCANNER` et aux administrateurs.
- `POST /api/tickets/scan {"code": "..."}` répond `valid`, `already_used` (avec l'heure du premier scan) ou `unknown`.
- **Une seule validation, même à deux scanners** : un unique `UPDATE ticket SET scanned_at = ... WHERE code = ...
  AND scanned_at IS NULL`.
- Un billet présenté à l'entrée ne peut plus être annulé.
- QR code lu avec `jsQR`, car Safari sur iPhone n'a pas l'API `BarcodeDetector`.

Version installable (le service worker n'est actif que dans la version compilée) :

```bash
docker compose --profile mobile up -d --build      # http://localhost:8080
```

#### Essai sur un téléphone

La caméra exige HTTPS. ⚠️ Le tunnel rend l'application accessible à quiconque connaît l'adresse, en mode
développement : changer d'abord **les trois** mots de passe de démonstration et arrêter le tunnel après l'essai.

```bash
docker compose exec api php bin/console app:user:password admin@eventflow.test
docker compose exec api php bin/console app:user:password user@eventflow.test
docker compose exec api php bin/console app:user:password scanner@eventflow.test
docker compose --profile tunnel up -d --build
docker compose logs tunnel            # adresse https://....trycloudflare.com
docker compose --profile tunnel stop tunnel
```

Sur iPhone : ouvrir l'adresse dans Safari, se connecter avec le compte scanner, « Contrôle », « Ouvrir la caméra ».
Pour installer : bouton Partager, puis « Sur l'écran d'accueil ».

## Pannes à démontrer

| Panne | Comportement |
|---|---|
| Stripe injoignable | message lisible, la place est rendue aussitôt |
| Worker arrêté | l'inscription réussit, le message attend dans RabbitMQ |
| Mailpit arrêté | 3 nouvelles tentatives (2 s, 6 s, 18 s), puis file `failed` |
| RabbitMQ arrêté | l'inscription réussit ; le `scheduler` redépose le billet au retour |
| Message rejoué | rien n'est renvoyé, le code du billet ne change pas |
| Réseau coupé au contrôle | la page annonce « NON vérifié » |

```bash
docker compose stop worker          # ou mailpit, rabbitmq ; puis « docker compose start ... »
docker compose exec api php bin/console messenger:failed:show
docker compose exec api php bin/console messenger:failed:retry <numéro> --force
docker compose exec api php bin/console app:demo:concurrency --users=20 --capacity=3
docker compose exec api php bin/console app:demo:double-scan --scanners=20
```

## Tests et CI

```bash
docker compose exec api php bin/phpunit                  # tests de l'API (base SQLite jetable)
docker compose exec api vendor/bin/php-cs-fixer check    # style PHP
docker compose exec front npm test -- --watch=false      # tests du front
docker compose exec front npm run lint                   # style du front
```

### Tests de bout en bout

| Scénario | Joué |
|---|---|
| Connexion → inscription payante → paiement Stripe de test → statut `paid` → billet PDF reçu | avec clé Stripe |
| Connexion → inscription gratuite → billet PDF reçu | toujours |
| Stripe inaccessible : message lisible, place rendue, aucun mail | sans clé Stripe |

Sur une stack jetable, sans toucher à la base de développement (sans clé Stripe, retirer `--profile stripe`) :

```bash
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml --profile stripe up -d --build --wait
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml run --rm e2e
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml --profile stripe --profile e2e down -v
```

Le premier lancement télécharge l'image Playwright (environ 3,6 Go). En cas d'échec, le rapport est dans
`e2e/playwright-report/`. La page de paiement appartient à Stripe : si elle change, adapter
`e2e/tests/stripe-checkout.ts`.

### Pipeline

La CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) lance quatre jobs à chaque push :

1. **api** : style PHP, validation de la configuration et du schéma, tests.
2. **front** : ESLint et Prettier, tests, build de production.
3. **smoke** : démarrage complet sur une machine vierge, puis vérifications.
4. **e2e** : tests de bout en bout. Le paiement n'y est testé que si le dépôt contient le secret
   `STRIPE_TEST_SECRET_KEY` (*Settings → Secrets and variables → Actions*) ; sinon un avertissement s'affiche.

## Limites connues

- Pas de remboursement automatique.
- Si le worker s'arrête exactement entre l'envoi du mail et son enregistrement, le même billet peut partir deux fois.
- Le contrôle des billets nécessite le réseau (pas de mode hors-ligne).

## Dépannage

| Symptôme | Piste |
|---|---|
| `api` reste « starting » longtemps | première installation en cours : `docker compose logs -f api` |
| La page Angular ne se recharge pas | attendre quelques secondes, sinon `docker compose restart front` |
| Les mails n'arrivent pas | `docker compose logs worker` et la file `messages` dans RabbitMQ |
| L'inscription payante reste en attente | le service `stripe` tourne-t-il ? `STRIPE_WEBHOOK_SECRET` est-il à jour ? |
| Repartir de zéro | `docker compose down -v` (efface la base et remet les mots de passe de démonstration) |
