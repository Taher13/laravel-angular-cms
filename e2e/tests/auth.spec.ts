import { test, expect } from '@playwright/test';
import {
  ADMIN_EMAIL,
  ADMIN_PASSWORD,
  BASE_URL,
  installCmsDevProxy,
  loginAsOwner,
} from './helpers';

test.describe('Authentication & Session Lifecycle', () => {
  test('redirects unauthenticated users to login page', async ({ page }) => {
    await installCmsDevProxy(page);
    await page.goto('/backend/posts');
    await page.waitForURL(/\/backend\/auth\/login/);
    await expect(page.locator('.login-box')).toBeVisible();
  });

  test('shows error toast on invalid credentials', async ({ page }) => {
    await installCmsDevProxy(page);
    await page.goto('/backend/auth/login');

    await page.fill('input[type="email"]', ADMIN_EMAIL);
    await page.fill('input[type="password"]', 'wrongpassword123');
    await page.click('button[type="submit"]');

    await expect(page.locator('.toast-error').first()).toContainText(
      'Email/Password is incorrect'
    );
    expect(page.url()).toContain('/auth/login');
  });

  test('logs in, loads /me profile, and logs out cleanly', async ({ page }) => {
    const token = await loginAsOwner(page);
    expect(token.split('.')).toHaveLength(3);

    // Verify user menu / Sign Out works
    await page.locator('.user-menu > a, li.dropdown.user.user-menu > a').first().click();
    const logoutBtn = page.locator('a[ng-click*="logout"]').first();
    await expect(logoutBtn).toBeVisible();
    await logoutBtn.click();

    await page.waitForURL(/\/backend\/auth\/login/);
    const storedAfterLogout = await page.evaluate(() => window.localStorage.getItem('emcoocms.token'));
    expect(storedAfterLogout).toBeNull();
  });

  test('automatically refreshes expired JWT and retries the failed API request', async ({ page }) => {
    const originalToken = await loginAsOwner(page);

    let simulatedExpiryOnce = false;
    let refreshCalled = false;
    let retriedPostsWithNewToken = false;

    await page.route('http://cms.dev/api/admin/auth/refresh-token', async (route) => {
      refreshCalled = true;
      const req = route.request();
      const response = await page.request.fetch(`${BASE_URL}/api/admin/auth/refresh-token`, {
        method: 'POST',
        headers: {
          Authorization: req.headers()['authorization'] || `Bearer ${originalToken}`,
        },
      });
      await route.fulfill({
        status: response.status(),
        headers: {
          ...response.headers(),
          'access-control-allow-origin': '*',
        },
        body: await response.body(),
      });
    });

    await page.route('http://cms.dev/api/admin/posts**', async (route) => {
      const req = route.request();
      if (req.method() === 'GET' && !simulatedExpiryOnce) {
        simulatedExpiryOnce = true;
        await route.fulfill({
          status: 401,
          contentType: 'application/json',
          headers: { 'access-control-allow-origin': '*' },
          body: JSON.stringify({
            status: false,
            status_code: 401,
            message: 'token_expired',
          }),
        });
        return;
      }

      if (req.method() === 'GET' && simulatedExpiryOnce) {
        const authHeader = req.headers()['authorization'] || '';
        if (authHeader.startsWith('Bearer ') && authHeader !== `Bearer ${originalToken}`) {
          retriedPostsWithNewToken = true;
        }
      }

      const targetUrl = req.url().replace('http://cms.dev', BASE_URL);
      const response = await page.request.fetch(targetUrl, {
        method: req.method(),
        headers: {
          Authorization: req.headers()['authorization'] || '',
          Accept: 'application/json',
        },
      });
      await route.fulfill({
        status: response.status(),
        headers: {
          ...response.headers(),
          'access-control-allow-origin': '*',
        },
        body: await response.body(),
      });
    });

    // Wait >1s so tymon/jwt-auth refresh generates a new iat/jti token
    await page.waitForTimeout(1100);
    await page.goto('/backend/posts');
    await expect(page.locator('section.content-header h1')).toBeVisible();

    await expect.poll(() => refreshCalled).toBe(true);
    await expect.poll(() => retriedPostsWithNewToken).toBe(true);

    const refreshedToken = await page.evaluate(() => {
      const raw = window.localStorage.getItem('emcoocms.token');
      return raw ? JSON.parse(raw) : '';
    });
    expect(refreshedToken).toBeTruthy();
    expect(refreshedToken).not.toBe(originalToken);
  });
});
