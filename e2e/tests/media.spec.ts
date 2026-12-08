import { test, expect } from '@playwright/test';
import { BASE_URL, loginAsOwner, uniqueSuffix } from './helpers';

// Valid 1x1 transparent PNG
const ONE_PX_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64'
);

test.describe('Media Library & Media Categories CRUD', () => {
  test('creates media category, uploads image, serves public file, moves, and deletes', async ({
    page,
  }) => {
    await loginAsOwner(page);
    const suffix = uniqueSuffix();
    const categoryName = `E2E Media Cat ${suffix}`;
    const fileName = `e2e-upload-${suffix}.png`;

    await page.goto('/backend/media');
    await expect(page.locator('section.content-header h1')).toBeVisible();

    // 1. Create media category inline
    await page.fill('input[ng-model="listCtrl.categoryFormData.name"]', categoryName);
    await page.locator('button[ng-click="listCtrl.addCategory()"]').click();
    const filterSelect = page.locator('select[ng-model="listCtrl.filter.category_ids[0]"]');
    await expect(filterSelect.locator('option', { hasText: categoryName })).toHaveCount(1);

    // 2. Upload image via ngFileUpload drop/select box and capture the created media record
    const uploadResponsePromise = page.waitForResponse(
      (resp) => resp.url().includes('/api/admin/media') && resp.request().method() === 'POST'
    );
    const [fileChooser] = await Promise.all([
      page.waitForEvent('filechooser'),
      page.locator('.ng-file-upload-drop-box').click(),
    ]);
    await fileChooser.setFiles({
      name: fileName,
      mimeType: 'image/png',
      buffer: ONE_PX_PNG,
    });

    const uploadResponse = await uploadResponsePromise;
    expect(uploadResponse.status()).toBe(200);
    const uploadJson = await uploadResponse.json();
    const uploadedUrl: string = uploadJson?.result?.url;
    expect(uploadedUrl).toBeTruthy();

    // Wait for upload success toast and target the exact newly uploaded row (never an existing image)
    await expect(page.locator('#toast-container')).toBeVisible({ timeout: 15_000 });
    const uploadedRow = page.locator('tbody tr', {
      has: page.locator(`a[href="${uploadedUrl}"]`),
    });
    await expect(uploadedRow).toBeVisible();

    // Verify public media URL is reachable and returns image/png
    const publicUrl = uploadedUrl.replace('http://cms.dev', BASE_URL);
    const imgResp = await page.request.get(publicUrl);
    expect(imgResp.status()).toBe(200);
    expect(imgResp.headers()['content-type']).toContain('image');

    // 3. Bulk move the uploaded media item into the newly created category
    await uploadedRow.locator('input[type="checkbox"]').check();
    const moveSelect = page.locator('select[ng-model="listCtrl.moveSelectedCategory"]');
    await moveSelect.selectOption({ label: categoryName });
    await page.locator('button[ng-click="listCtrl.bulkMove()"]').click();
    await expect(page.locator('.toast-success')).toBeVisible();

    // 4. Delete the uploaded media item via its row dropdown
    await uploadedRow.locator('button.dropdown-toggle').click();
    await uploadedRow.locator('a[ng-click="listCtrl.remove(row)"]').click();
    await expect(uploadedRow).toHaveCount(0);

    // 5. Delete the created media category (confirm Bootstrap modal via ng-really-click)
    await filterSelect.selectOption({ label: categoryName });
    await page.locator('button[ng-really-click="listCtrl.removeCategory()"]').click();
    await page.locator('.modal .btn-primary').click();
    await expect(filterSelect.locator('option', { hasText: categoryName })).toHaveCount(0);
  });
});
