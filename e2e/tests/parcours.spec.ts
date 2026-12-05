import { expect, test } from '@playwright/test';
import { payWithTestCard } from './stripe-checkout';
import {
  createEvent,
  deleteEvent,
  eventCard,
  expectNoTicketByMail,
  expectTicketByMail,
  login,
  registrationStatus,
  TestEvent,
} from './support';

/** Vrai quand la clé Stripe de test est fournie à Docker Compose (voir compose.yaml, service e2e). */
const STRIPE = process.env.E2E_STRIPE === '1';

let event: TestEvent | undefined;

test.afterEach(async ({ request }) => {
  if (event) {
    await deleteEvent(request, event);
    event = undefined;
  }
});

test('événement payant : connexion, inscription, paiement Stripe de test, billet par mail', async ({
  page,
  request,
}) => {
  test.skip(!STRIPE, 'Pas de clé Stripe de test : voir README.md (tests de bout en bout).');
  event = await createEvent(request, 'E2E concert payant', 500);

  await login(page);
  await eventCard(page, event).getByRole('button', { name: "S'inscrire" }).click();
  await payWithTestCard(page);

  await page.waitForURL(/\/events\?.*payment=success/, { timeout: 60_000 });
  // Le retour sur le site ne prouve rien : on attend que le webhook ait fait passer l'inscription à « paid »
  await expect
    .poll(() => registrationStatus(request, event!), {
      message:
        'Webhook non reçu : le service stripe tourne-t-il ? STRIPE_WEBHOOK_SECRET est-il à jour ?',
      timeout: 60_000,
    })
    .toBe('paid');
  await page.reload();
  await expect(eventCard(page, event).getByText('Inscrit', { exact: true })).toBeVisible();

  await expectTicketByMail(request, event);
});

test('événement gratuit : connexion, inscription, billet par mail', async ({ page, request }) => {
  event = await createEvent(request, 'E2E atelier gratuit', 0);

  await login(page);
  const card = eventCard(page, event);
  await card.getByRole('button', { name: "S'inscrire" }).click();

  await expect(card.getByText('Inscrit', { exact: true })).toBeVisible();
  await expectTicketByMail(request, event);
});

test('panne : sans accès à Stripe, message lisible et place rendue', async ({ page, request }) => {
  test.skip(STRIPE, 'Stripe est configuré : ce scénario se joue sans clé.');
  event = await createEvent(request, 'E2E paiement indisponible', 500);

  await login(page);
  const card = eventCard(page, event);
  await card.getByRole('button', { name: "S'inscrire" }).click();

  await expect(page.getByRole('alert')).toContainText(/paiement/i);
  await expect(card).toContainText('5 place(s) restante(s) sur 5');
  await expect(card.getByRole('button', { name: "S'inscrire" })).toBeEnabled();
  await expectNoTicketByMail(request, event);
});
