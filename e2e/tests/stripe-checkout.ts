import { expect, Frame, Page } from '@playwright/test';

/** Carte de test publiée par Stripe (https://docs.stripe.com/testing) : aucun argent ne circule. */
const TEST_CARD = { number: '4242 4242 4242 4242', expiry: '12 / 34', cvc: '123' };

/**
 * Remplit la page Checkout hébergée par Stripe.
 * Cette page n'est pas à nous : si Stripe la modifie, c'est ici qu'il faut adapter les sélecteurs.
 */
export async function payWithTestCard(page: Page): Promise<void> {
  await page.waitForURL(/^https:\/\/checkout\.stripe\.com\//);
  // Garde-fou : on ne saisit rien hors d'une session de test
  expect(page.url()).toContain('/cs_test_');

  const form = await cardForm(page);
  // Le pays proposé dépend de l'adresse IP (la CI n'est pas en France) : on le fixe
  await form.locator('#payment-countryInput').selectOption('FR');
  await form.locator('#payment-numberInput').fill(TEST_CARD.number);
  await form.locator('#payment-expiryInput').fill(TEST_CARD.expiry);
  await form.locator('#payment-cvcInput').fill(TEST_CARD.cvc);
  await form.locator('#payment-nameInput').fill('Membre de test');
  // « Enregistrer mes informations » (Link) exigerait un numéro de téléphone
  const saveForLater = form.locator('#payment-linkOptInInput');
  if ((await saveForLater.count()) && (await saveForLater.isChecked())) {
    await saveForLater.uncheck({ force: true });
  }

  await form.locator('[data-testid="payment-form-submit-button"]').click();
}

/** Les champs de carte sont dans un des cadres (iframes) sécurisés de la page. */
async function cardForm(page: Page): Promise<Frame> {
  let form: Frame | undefined;
  await expect
    .poll(
      async () => {
        for (const frame of page.frames()) {
          if (await frame.locator('#payment-numberInput').count().catch(() => 0)) {
            form = frame;
          }
        }
        return form !== undefined;
      },
      { message: 'Formulaire de carte introuvable sur la page Stripe', timeout: 45_000 },
    )
    .toBe(true);

  return form!;
}
