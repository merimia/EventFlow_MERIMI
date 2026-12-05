import { FullConfig, request } from '@playwright/test';

/** Attend que le front (premier build Angular compris) et l'API derrière son proxy répondent. */
export default async function globalSetup(config: FullConfig): Promise<void> {
  const baseURL = config.projects[0].use.baseURL!;
  const context = await request.newContext({ baseURL });
  const deadline = Date.now() + 240_000;
  let lastProblem = '';

  while (Date.now() < deadline) {
    try {
      const front = await context.get('/');
      // Sans jeton, l'API doit répondre 401 : elle est donc bien jointe
      const api = await context.get('/api/events');
      if (front.ok() && api.status() === 401) {
        await context.dispose();
        return;
      }
      lastProblem = `front ${front.status()}, API ${api.status()}`;
    } catch (error) {
      lastProblem = String(error);
    }
    await new Promise((resolve) => setTimeout(resolve, 2000));
  }

  throw new Error(`L'application ne répond pas sur ${baseURL} (${lastProblem}).`);
}
