import { expect, seedToken, test } from './fixtures';

// The AngularJS settings feature (backend/src/app/components/setting/) is a
// client-side service with hardcoded defaults; the Laravel API exposes no
// settings route. These tests pin that behavior: same keys/defaults, and no
// settings-related network calls on load or save.

const DEFAULTS = {
  store_name: 'YOOV CMS',
  store_email: 'mark@yoov.com',
  store_address: '',
  store_phone: '',
  timezone: 'Asia/Hong_Kong',
  currency: 'HKD',
  meta_title: '',
  meta_description: '',
  meta_keywords: '',
};

test.describe('settings page', () => {
  test.beforeEach(async ({ page }) => {
    await seedToken(page);
  });

  test('loads the legacy default settings', async ({ page, api }) => {
    await page.goto('/settings');
    await expect(page.getByRole('heading', { name: 'Settings' })).toBeVisible();
    for (const [name, value] of Object.entries(DEFAULTS)) {
      await expect(page.locator(`[name="${name}"]`)).toHaveValue(value);
    }
    await expect(page.locator('[name="active"]')).toBeChecked();
    expect(api.calls.map((r) => new URL(r.url()).pathname)).toEqual(['/api/admin/me']);
  });

  test('saves edits and keeps them across in-app navigation without API calls', async ({ page, api }) => {
    await page.goto('/settings');
    await page.locator('[name="store_name"]').fill('EMCOO CMS');
    await page.locator('[name="currency"]').fill('USD');
    await page.locator('[name="active"]').uncheck();
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('status')).toHaveText('Settings saved');

    await page.getByRole('link', { name: 'Dashboard' }).click();
    await expect(page).toHaveURL('/');
    await page.getByRole('link', { name: 'Settings' }).click();
    await expect(page).toHaveURL('/settings');

    await expect(page.locator('[name="store_name"]')).toHaveValue('EMCOO CMS');
    await expect(page.locator('[name="currency"]')).toHaveValue('USD');
    await expect(page.locator('[name="active"]')).not.toBeChecked();
    expect(api.calls.map((r) => new URL(r.url()).pathname)).toEqual(['/api/admin/me']);
  });

  test('save is disabled when store name is empty', async ({ page, api }) => {
    await page.goto('/settings');
    await page.locator('[name="store_name"]').fill('');
    await expect(page.getByRole('button', { name: 'Save' })).toBeDisabled();
  });
});
