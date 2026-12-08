import { Page, expect } from '@playwright/test';

export const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL || 'admin@emcoo.com';
export const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD || 'adminmark';
export const BASE_URL = process.env.E2E_BASE_URL || 'http://127.0.0.1:8080';

/**
 * The legacy AngularJS bundle (api/public/assets-backend/scripts/app-*.js) has
 * `http://cms.dev/api/admin` compiled as its Restangular base URL.
 * This proxy transparently forwards `http://cms.dev/*` requests to `BASE_URL`
 * without modifying any application code.
 */
export async function installCmsDevProxy(page: Page): Promise<void> {
  await page.route('http://cms.dev/**', async (route) => {
    try {
      const req = route.request();
      const targetUrl = req.url().replace('http://cms.dev', BASE_URL);
      const headers: Record<string, string> = {};
      for (const [k, v] of Object.entries(req.headers())) {
        const lower = k.toLowerCase();
        if (lower === 'host' || lower === 'content-length') continue;
        headers[k] = v;
      }

      const postData = req.postDataBuffer();
      const response = await page.request.fetch(targetUrl, {
        method: req.method(),
        headers,
        data: postData ?? undefined,
      });

      const respHeaders: Record<string, string> = {
        ...response.headers(),
        'access-control-allow-origin': '*',
        'access-control-allow-headers': 'Authorization, Content-Type, X-Requested-With',
        'access-control-allow-methods': 'GET, POST, PUT, DELETE, OPTIONS',
      };

      const body = await response.body();
      await route.fulfill({
        status: response.status(),
        headers: respHeaders,
        body,
      });
    } catch {
      // Ignore in-flight requests aborted when the page/context closes at end of test.
      await route.abort().catch(() => {});
    }
  });
}

export async function loginAsOwner(page: Page): Promise<string> {
  await installCmsDevProxy(page);
  await page.goto('/backend/auth/login');
  await expect(page.locator('input[type="email"]')).toBeVisible();

  await page.fill('input[type="email"]', ADMIN_EMAIL);
  await page.fill('input[type="password"]', ADMIN_PASSWORD);
  await page.click('button[type="submit"]');

  await page.waitForURL((url) => !url.pathname.includes('/auth/login'), { timeout: 15_000 });
  await expect(page.locator('.main-sidebar, aside.main-sidebar')).toBeVisible({ timeout: 15_000 });

  const token = await page.evaluate(() => {
    const raw = window.localStorage.getItem('emcoocms.token');
    return raw ? JSON.parse(raw) : '';
  });
  expect(token).toBeTruthy();
  return token;
}

export function uniqueSuffix(): string {
  return `${Date.now()}-${Math.floor(Math.random() * 10000)}`;
}
