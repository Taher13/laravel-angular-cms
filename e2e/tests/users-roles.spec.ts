import { test, expect } from '@playwright/test';
import { loginAsOwner, uniqueSuffix } from './helpers';

test.describe('Users & Roles CRUD', () => {
  test('creates, edits, searches, and deletes a user', async ({ page }) => {
    await loginAsOwner(page);
    const suffix = uniqueSuffix();
    const firstName = `Priya${suffix}`;
    const updatedFirstName = `PriyaEdit${suffix}`;
    const lastName = 'Reviewer';
    const email = `priya-${suffix}@example.com`;

    await page.goto('/backend/users');
    await expect(page.locator('section.content-header h1')).toBeVisible();
    await page.locator('section.content a[ui-sref="main.user-create"]').click();
    await page.waitForURL(/\/backend\/users\/create/);

    await page.fill('#lastname', lastName);
    await page.fill('#firstname', firstName);
    await page.fill('#email', email);
    await page.fill('#password', 'secret1234');

    // Save -> transitions to edit state
    await page.locator('button[ng-click="formCtrl.save()"]').click();
    await page.waitForURL(/\/backend\/users\/\d+\/edit/);
    await expect(page.locator('#firstname')).toHaveValue(firstName);

    // Edit firstname and Save & Exit -> returns to list
    await page.fill('#firstname', updatedFirstName);
    await page.locator('button[ng-click="formCtrl.saveAndExit()"]').click();
    await page.waitForURL(/\/backend\/users$/);

    // Search for updated user
    await page.fill('input[ng-model="listCtrl.filter.search"]', updatedFirstName);
    await page.locator('button[callback="listCtrl.filterAction()"]').click();

    const row = page.locator('tbody tr', { hasText: updatedFirstName });
    await expect(row).toBeVisible();

    // Remove user via dropdown menu
    await row.locator('button.dropdown-toggle').click();
    await row.locator('a[ng-click="listCtrl.remove(row)"]').click();
    await expect(page.locator('tbody tr', { hasText: updatedFirstName })).toHaveCount(0);
  });

  test('lists roles without owner, creates, updates, and deletes a role inline', async ({
    page,
  }) => {
    await loginAsOwner(page);
    const suffix = uniqueSuffix();
    const roleSlug = `editor_${suffix}`;
    const roleDisplay = `Editor ${suffix}`;
    const updatedDisplay = `Editor Updated ${suffix}`;

    await page.goto('/backend/roles');
    await expect(page.locator('section.content-header h1')).toBeVisible();

    // Owner role must not be shown in editable table
    await expect(page.locator('tbody input[ng-model="row.name"][value="owner"]')).toHaveCount(0);

    // Add a new inline role row
    await page.locator('button[ng-click="listCtrl.add()"]').click();
    const newRow = page.locator('tbody tr').last();
    await newRow.locator('input[ng-model="row.name"]').fill(roleSlug);
    await newRow.locator('input[ng-model="row.display_name"]').fill(roleDisplay);

    // Select the first permission checkbox and Save
    await newRow.locator('input[type="checkbox"][checklist-model]').first().check();
    await newRow.locator('button[ng-click="listCtrl.save(row)"]').click();
    await expect(page.locator('.toast-success')).toBeVisible();

    // Update display name and Save again
    await newRow.locator('input[ng-model="row.display_name"]').fill(updatedDisplay);
    await newRow.locator('button[ng-click="listCtrl.save(row)"]').click();
    await expect(page.locator('.toast-success').last()).toBeVisible();

    // Remove the created role
    await newRow.locator('button.dropdown-toggle').click();
    await newRow.locator('a[ng-click="listCtrl.remove(row)"]').click();
    await expect(
      page.locator('tbody tr').filter({ has: page.locator(`input[ng-model="row.name"]`) })
    ).not.toContainText(updatedDisplay);
  });
});
