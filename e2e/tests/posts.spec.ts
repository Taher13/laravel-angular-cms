import { test, expect } from '@playwright/test';
import { loginAsOwner, uniqueSuffix } from './helpers';

test.describe('Posts CRUD & Filtering', () => {
  test('creates, generates slug, edits, filters, and deletes a post', async ({ page }) => {
    await loginAsOwner(page);
    const suffix = uniqueSuffix();
    const title = `E2E Post ${suffix}`;
    const updatedTitle = `E2E Post Updated ${suffix}`;

    // Navigate to Posts list and open Create form
    await page.goto('/backend/posts');
    await expect(page.locator('section.content-header h1')).toBeVisible();
    await page.locator('section.content a[ui-sref="main.post-create"]').click();
    await page.waitForURL(/\/backend\/posts\/create/);

    // Fill title and generate slug via POST /api/admin/slug
    await page.fill('#title', title);
    await page.locator('button[ng-click="formCtrl.generateSlug()"]').click();
    await expect(page.locator('#slug')).toHaveValue(`e2e-post-${suffix}`);

    // Fill rich text content (textAngular)
    const taEditor = page.locator('[contenteditable="true"]').first();
    await taEditor.click();
    await taEditor.fill(`Body content for ${title}`);

    // Click Save -> redirects to /posts/:id/edit
    await page.locator('button[ng-click="formCtrl.save()"]').click();
    await page.waitForURL(/\/backend\/posts\/\d+\/edit/);
    await expect(page.locator('#title')).toHaveValue(title);

    // Edit title and click Save & Exit -> redirects to /posts
    await page.fill('#title', updatedTitle);
    await page.locator('button[ng-click="formCtrl.saveAndExit()"]').click();
    await page.waitForURL(/\/backend\/posts$/);

    // Search for the updated post
    await page.fill('input[ng-model="listCtrl.filter.search"]', updatedTitle);
    await page.locator('button[callback="listCtrl.filterAction()"]').click();
    const row = page.locator('tbody tr', { hasText: updatedTitle });
    await expect(row).toBeVisible();

    // Open Edit and delete from the edit form
    await row.locator('a[href*="/edit"]').click();
    await page.waitForURL(/\/backend\/posts\/\d+\/edit/);
    await page.locator('button[ng-click="formCtrl.delete()"]').click();
    await page.waitForURL(/\/backend\/posts$/);

    // Verify deleted post no longer appears
    await page.fill('input[ng-model="listCtrl.filter.search"]', updatedTitle);
    await page.locator('button[callback="listCtrl.filterAction()"]').click();
    await expect(page.locator('tbody tr', { hasText: updatedTitle })).toHaveCount(0);
  });
});
