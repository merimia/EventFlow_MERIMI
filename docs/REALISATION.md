# Réalisation des tickets 1 à 3 et des bonus A et B : choix et démonstrations

## Ticket 1 : inscription et jauge

| Route | Rôle |
|---|---|
| `POST /api/registrations` `{"eventId": 3}` | s'inscrire |
| `GET /api/registrations` | **mes** inscriptions |
| `DELETE /api/registrations/{id}` | annuler (la ligne passe à `cancelled`) |
| `GET /api/events` | expose `remainingPlaces` et `myRegistrationStatus` |

**Concurrence** (`RegistrationService::register`), requête par requête quand A et B visent la dernière place :

1. A : `BEGIN`, puis `SELECT ... FROM event WHERE id = 3 FOR UPDATE` : A verrouille l'événement.
2. B : `BEGIN`, même `SELECT ... FOR UPDATE` : B **attend**.
3. A : `SELECT COUNT(*)` des inscriptions actives, `INSERT`, `COMMIT` : le verrou tombe.
4. B obtient le verrou, refait son `COUNT` (qui voit la ligne de A), constate « complet » : réponse 409.

La contrainte unique `(user_id, event_id)` garantit l'absence de doublon même sans le code PHP.

**Places restantes calculées** (`COUNT`) plutôt que stockées : aucun compteur à maintenir ni à désynchroniser.
En contrepartie, une requête de plus à la lecture (une seule pour toute la liste).

Démonstration :

```bash
docker compose exec api php bin/console app:demo:concurrency --users=20 --capacity=3
```

## Ticket 2 : paiement Stripe

Navigateur → API (inscription `pending_payment`) → API crée la session Checkout → navigateur chez Stripe →
Stripe → webhook `POST /api/webhooks/stripe` → API passe l'inscription à `paid` → message `GenerateTicket`.

- **Le webhook fait foi** : n'importe qui peut ouvrir l'URL de succès. La signature prouve que l'appel vient de Stripe.
- **Idempotence** : l'identifiant de chaque événement traité est une clé primaire (`processed_stripe_event`),
  écrite dans la même transaction que ses effets.
- **La session doit correspondre** : un même compte Stripe de test sert au poste et à la CI, qui reçoivent donc
  les webhooks l'un de l'autre. Un paiement dont la session n'est pas celle de l'inscription est ignoré.
- **Délai : 31 minutes** (minimum imposé par Stripe : 30). Ensuite, le webhook `checkout.session.expired`
  ou le service `scheduler` libère la place.
- **Stripe injoignable** : réponse 503 lisible, la place est rendue aussitôt.
- **Annulation d'une attente de paiement** : la session Stripe est d'abord expirée, pour que personne ne paie
  une place libérée. Une inscription **payée** ne s'annule pas en ligne (pas de remboursement automatique).

Configuration (clés de **test** uniquement) :

1. `api/.env.local` : `STRIPE_SECRET_KEY=sk_test_...`
2. `.env` à la racine : `STRIPE_API_KEY=sk_test_...`
3. `docker compose --profile stripe up -d stripe`, puis `docker compose logs stripe`
4. `api/.env.local` : `STRIPE_WEBHOOK_SECRET=whsec_...`

## Ticket 3 : billet PDF et QR code

Le billet (UUID v4) est créé **dans la même transaction** que la confirmation. Après le `COMMIT`, un message
`GenerateTicket` part dans RabbitMQ. Le worker génère le PDF et l'envoie directement en SMTP.

| Panne | Comportement |
|---|---|
| Worker arrêté | l'inscription réussit, le message attend dans RabbitMQ |
| Mailpit arrêté | 3 nouvelles tentatives (2 s, 6 s, 18 s), puis file `failed` ; `messenger:failed:retry` |
| RabbitMQ arrêté | l'inscription réussit, le billet reste « non déposé » ; `app:maintenance` (chaque minute) le redépose |
| Message rejoué | `sentAt` est renseigné : rien n'est renvoyé, et le code du billet ne change jamais |

Pour rejouer un message en échec : `messenger:failed:show` donne son numéro, puis
`messenger:failed:retry <numéro> --force`.

Les tests PHPUnit forcent une base SQLite jetable (`phpunit.dist.xml`) : sans cela, lancés dans Docker, ils
videraient la base de développement.

Limite connue : si le worker meurt exactement entre l'envoi SMTP et l'écriture de `sentAt`, le **même** billet
peut partir deux fois.

## Bonus A : application de contrôle des billets

- Page « Contrôle » réservée à `ROLE_SCANNER` (compte `scanner@eventflow.test`) et aux administrateurs.
- `POST /api/tickets/scan {"code": "..."}` répond `valid`, `already_used` (avec `firstScanAt`) ou `unknown`.
- **Une seule validation, même à deux scanners** : un unique `UPDATE ticket SET scanned_at = ... WHERE code = ...
  AND scanned_at IS NULL`. La base ne modifie la ligne qu'une fois. Démonstration :
  `docker compose exec api php bin/console app:demo:double-scan --scanners=20`
- Un billet présenté à l'entrée ne peut plus être annulé.
- QR code lu avec `jsQR` : Safari sur iPhone n'a pas l'API `BarcodeDetector`.
- Pas de mode hors-ligne : sans réseau, la page annonce « NON vérifié ».

**Application installable** : le service worker n'est actif que dans la version compilée.

```bash
docker compose --profile mobile up -d --build      # http://localhost:8080
```

### Essai sur un téléphone (HTTPS obligatoire pour la caméra)

⚠️ Le tunnel rend l'application accessible à quiconque connaît l'adresse, en mode développement.
Changez d'abord **les trois** mots de passe de démonstration, et arrêtez le tunnel après l'essai.

```bash
docker compose exec api php bin/console app:user:password admin@eventflow.test
docker compose exec api php bin/console app:user:password user@eventflow.test
docker compose exec api php bin/console app:user:password scanner@eventflow.test
docker compose --profile tunnel up -d --build
docker compose logs tunnel            # adresse https://....trycloudflare.com
docker compose --profile tunnel stop tunnel
```

`docker compose down -v` remet les mots de passe à `password`.

Sur iPhone : ouvrir l'adresse dans Safari, se connecter avec le compte scanner, « Contrôle », « Ouvrir la caméra ».
Pour installer : bouton Partager, puis « Sur l'écran d'accueil ». L'adresse change à chaque redémarrage du tunnel.

## Bonus B : test de bout en bout (Playwright)

Un vrai navigateur (Chromium) déroule les parcours sur l'application démarrée. Code dans [`e2e/`](../e2e/).

| Scénario | Joué |
|---|---|
| Connexion → inscription payante → page Stripe, carte de test `4242…` → statut `paid` → billet PDF dans Mailpit | avec clé Stripe |
| Connexion → inscription gratuite → billet PDF dans Mailpit | toujours |
| Stripe inaccessible : message lisible, place rendue, aucun mail | sans clé Stripe |

**Sur son poste**, avec une stack jetable : base neuve, la base de développement n'est pas touchée.
Sans clé Stripe, retirer `--profile stripe`.

```bash
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml --profile stripe up -d --build --wait
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml run --rm e2e
docker compose -p eventflow-e2e -f compose.yaml -f compose.e2e.yaml --profile stripe --profile e2e down -v
```

Le premier lancement télécharge l'image Playwright (environ 3,6 Go). Sur un clone propre, la stack habituelle
convient aussi : `docker compose --profile stripe up -d --wait`, puis `docker compose run --rm e2e` (si les
mots de passe de démonstration ont changé : variables `E2E_USER_PASSWORD` et `E2E_ADMIN_PASSWORD`).
En cas d'échec, le rapport avec capture et trace est dans `e2e/playwright-report/`.

**Dans la CI**, le job `e2e` suit `smoke`. Pour qu'il joue le paiement, ajouter dans le dépôt GitHub
(*Settings → Secrets and variables → Actions*) un secret `STRIPE_TEST_SECRET_KEY` contenant la clé `sk_test_...`.
Sans ce secret, le job réussit mais affiche un avertissement : **le paiement n'est alors pas testé**.

Choix à savoir expliquer :

- Le test n'accepte pas l'URL de succès comme preuve : il attend le statut `paid`, donc le webhook.
- Le mail est vérifié par l'API de Mailpit, ce qui prouve toute la chaîne RabbitMQ → worker → SMTP.
- Chaque test crée puis supprime son événement : il peut être rejoué sur la même base.
- Le conteneur de test partage le réseau du front, pour que `localhost:4200` (adresse de retour de Stripe) existe.
- Limite : la page de paiement appartient à Stripe. Si elle change, adapter `e2e/tests/stripe-checkout.ts`.
