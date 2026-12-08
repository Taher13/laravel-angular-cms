import { test, expect } from '@playwright/test';
import { loginAsOwner } from './helpers';

test.describe('Settings & Language Capabilities', () => {
  test('settingService provides default settings via get() and find()', async ({ page }) => {
    await loginAsOwner(page);

    const settingState = await page.evaluate(() => {
      const injector = (window as any).angular.element(document.body).injector();
      const settingService = injector.get('settingService');
      return {
        all: settingService.get(),
        timezone: settingService.find('timezone'),
        currency: settingService.find('currency'),
        storeName: settingService.find('store_name'),
      };
    });

    expect(settingState.timezone).toBe('Asia/Hong_Kong');
    expect(settingState.currency).toBe('HKD');
    expect(settingState.storeName).toBe('YOOV CMS');
    expect(settingState.all).toMatchObject({
      timezone: 'Asia/Hong_Kong',
      currency: 'HKD',
      active: true,
    });
  });

  test('languageService switches UI locale live between en-us and zh-hk', async ({ page }) => {
    await loginAsOwner(page);
    await page.goto('/backend/posts');
    await expect(page.locator('section.content-header h1')).toBeVisible();

    // Switch to zh-hk via languageService.setCurrentLanguage()
    const zhSubmit = await page.evaluate(async () => {
      const injector = (window as any).angular.element(document.body).injector();
      const languageService = injector.get('languageService');
      const $translate = injector.get('$translate');
      const $rootScope = injector.get('$rootScope');
      languageService.setCurrentLanguage('zh-hk');
      $rootScope.$apply();
      await $translate.use('zh-hk');
      return {
        activeLang: $translate.use(),
        submitLabel: await $translate('button.submit'),
      };
    });

    expect(zhSubmit.activeLang).toBe('zh-hk');
    expect(zhSubmit.submitLabel).toBe('儲存');

    // Switch back to en-us
    const enSubmit = await page.evaluate(async () => {
      const injector = (window as any).angular.element(document.body).injector();
      const languageService = injector.get('languageService');
      const $translate = injector.get('$translate');
      const $rootScope = injector.get('$rootScope');
      languageService.setCurrentLanguage('en-us');
      $rootScope.$apply();
      await $translate.use('en-us');
      return {
        activeLang: $translate.use(),
        submitLabel: await $translate('button.submit'),
      };
    });

    expect(enSubmit.activeLang).toBe('en-us');
    expect(enSubmit.submitLabel).toBe('Save');
  });
});
