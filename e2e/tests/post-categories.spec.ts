import { test, expect } from '@playwright/test';
import { loginAsOwner, uniqueSuffix } from './helpers';

test.describe('Post Categories CRUD', () => {
  test('creates, generates slug, edits, and deletes a post category', async ({ page }) => {
    await loginAsOwner(page);
    const suffix = uniqueSuffix();
    const catName = `E2E Category ${suffix}`;
    const updatedName = `E2E Category Updated ${suffix}`;

    // Navigate to Post Categories tree
    await page.goto('/backend/posts/categories');
    await expect(page.locator('section.content-header h1')).toBeVisible();

    // Open Create Category form
    await page.locator('a[ui-sref="main.post-category-create"]').click();
    await page.waitForURL(/\/backend\/posts\/categories\/create/);

    await page.fill('#title', catName);
    await page.fill('#description', `Description for ${catName}`);
    await page.locator('button[ng-click="formCtrl.generateSlug()"]').click();
    await expect(page.locator('#slug')).toHaveValue(`e2e-category-${suffix}`);

    // Save & Exit -> returns to tree
    await page.locator('button[ng-click="formCtrl.saveAndExit()"]').click();
    await page.waitForURL(/\/backend\/posts\/categories$/);

    const node = page.locator('.tree-node-content', { hasText: catName });
    await expect(node).toBeVisible();

    // Edit category
    await node.locator('a[ui-sref*="post-category-edit"]').click();
    await page.waitForURL(/\/backend\/posts\/categories\/\d+\/edit/);
    await page.fill('#title', updatedName);
    await page.locator('button[ng-click="formCtrl.saveAndExit()"]').click();
    await page.waitForURL(/\/backend\/posts\/categories$/);

    const updatedNode = page.locator('.tree-node-content', { hasText: updatedName });
    await expect(updatedNode).toBeVisible();

    // Delete category from tree
    await updatedNode.locator('a[ng-click="listCtrl.delete(this)"]').click();
    await expect(page.locator('.tree-node-content', { hasText: updatedName })).toHaveCount(0);
  });
});
