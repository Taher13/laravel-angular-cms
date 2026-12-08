import { expect, seedToken, test } from './fixtures';

test.describe('auth guard', () => {
  for (const path of ['/', '/settings', '/404']) {
    test(`redirects unauthenticated ${path} to /login`, async ({ page, api }) => {
      await page.goto(path);
      await expect(page).toHaveURL('/login');
      await expect(page.getByRole('button', { name: 'Login' })).toBeVisible();
      expect(api.callsTo('GET', '/api/admin/me')).toHaveLength(0);
    });
  }

  test('allows access when a token is stored (AngularJS storage format)', async ({ page, api }) => {
    await seedToken(page);
    await page.goto('/settings');
    await expect(page).toHaveURL('/settings');
    await expect(page.getByRole('heading', { name: 'Settings' })).toBeVisible();
  });

  test('unknown routes fall back to the dashboard', async ({ page, api }) => {
    await seedToken(page);
    await page.goto('/does-not-exist');
    await expect(page).toHaveURL('/');
  });
});
