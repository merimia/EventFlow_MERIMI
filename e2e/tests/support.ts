import { APIRequestContext, expect, Locator, Page } from '@playwright/test';

export const MEMBER = {
  email: 'user@eventflow.test',
  password: process.env.E2E_USER_PASSWORD || 'password',
};

const ADMIN = {
  email: 'admin@eventflow.test',
  password: process.env.E2E_ADMIN_PASSWORD || 'password',
};

const MAILPIT_URL = process.env.MAILPIT_URL ?? 'http://localhost:8025';

export interface TestEvent {
  id: number;
  title: string;
}

export async function apiToken(
  request: APIRequestContext,
  user: { email: string; password: string },
): Promise<string> {
  const response = await request.post('/api/login', { data: user });
  expect(
    response.ok(),
    `Connexion refusée pour ${user.email}. Mot de passe changé ? Voir README.md (tests de bout en bout).`,
  ).toBeTruthy();

  return (await response.json()).token;
}

/** Chaque test crée son événement : il peut être rejoué sur la même base. */
export async function createEvent(
  request: APIRequestContext,
  title: string,
  priceCents: number,
): Promise<TestEvent> {
  const response = await request.post('/api/events', {
    headers: {
      Authorization: `Bearer ${await apiToken(request, ADMIN)}`,
      'Content-Type': 'application/ld+json',
    },
    data: {
      title: `${title} ${Date.now()}`,
      startsAt: new Date(Date.now() + 30 * 24 * 3600 * 1000).toISOString(),
      location: 'Salle des tests',
      capacity: 5,
      priceCents,
    },
  });
  expect(response.status()).toBe(201);

  return response.json();
}

export async function deleteEvent(request: APIRequestContext, event: TestEvent): Promise<void> {
  await request.delete(`/api/events/${event.id}`, {
    headers: { Authorization: `Bearer ${await apiToken(request, ADMIN)}` },
  });
}

/** Connexion par l'interface, comme un membre. */
export async function login(page: Page): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Email').fill(MEMBER.email);
  await page.getByLabel('Mot de passe').fill(MEMBER.password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByRole('heading', { name: 'Événements à venir' })).toBeVisible();
}

export function eventCard(page: Page, event: TestEvent): Locator {
  return page.locator('li.card').filter({ hasText: event.title });
}

export async function registrationStatus(
  request: APIRequestContext,
  event: TestEvent,
): Promise<string | null> {
  const response = await request.get(`/api/events/${event.id}`, {
    headers: { Authorization: `Bearer ${await apiToken(request, MEMBER)}` },
  });

  return (await response.json()).myRegistrationStatus ?? null;
}

interface MailSummary {
  ID: string;
  Subject: string;
  To: { Address: string }[];
}

async function ticketMails(request: APIRequestContext, event: TestEvent): Promise<MailSummary[]> {
  const response = await request.get(`${MAILPIT_URL}/api/v1/messages?limit=100`);
  expect(response.ok()).toBeTruthy();
  const { messages } = (await response.json()) as { messages: MailSummary[] };

  return messages.filter(
    (mail) =>
      mail.Subject === `Votre billet : ${event.title}` &&
      mail.To.some((to) => to.Address === MEMBER.email),
  );
}

/** Le mail arrive par la chaîne complète : RabbitMQ, worker, SMTP, Mailpit. */
export async function expectTicketByMail(
  request: APIRequestContext,
  event: TestEvent,
): Promise<void> {
  await expect
    .poll(async () => (await ticketMails(request, event)).length, {
      message: 'Billet jamais reçu dans Mailpit (voir les logs du worker)',
      timeout: 60_000,
    })
    .toBe(1);

  const [mail] = await ticketMails(request, event);
  const detail = await (await request.get(`${MAILPIT_URL}/api/v1/message/${mail.ID}`)).json();
  const ticket = detail.Attachments.find(
    (file: { ContentType: string }) => file.ContentType === 'application/pdf',
  );
  expect(ticket, 'Pièce jointe PDF absente').toBeTruthy();

  const pdf = await request.get(`${MAILPIT_URL}/api/v1/message/${mail.ID}/part/${ticket.PartID}`);
  expect((await pdf.body()).subarray(0, 4).toString()).toBe('%PDF');
}

export async function expectNoTicketByMail(
  request: APIRequestContext,
  event: TestEvent,
): Promise<void> {
  expect(await ticketMails(request, event)).toHaveLength(0);
}
