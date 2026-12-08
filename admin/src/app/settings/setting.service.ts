import { Injectable } from '@angular/core';

export interface Settings {
  store_name: string;
  store_email: string;
  store_address: string;
  store_phone: string;
  timezone: string;
  currency: string;
  active: boolean;
  meta_title: string;
  meta_description: string;
  meta_keywords: string;
}

/**
 * Port of `backend/src/app/components/setting/setting.service.js`.
 * The legacy service is client-side only (no settings API route exists),
 * so this keeps the same keys and defaults in memory.
 */
@Injectable({ providedIn: 'root' })
export class SettingService {
  private settings: Settings = {
    store_name: 'YOOV CMS',
    store_email: 'mark@yoov.com',
    store_address: '',
    store_phone: '',
    timezone: 'Asia/Hong_Kong',
    currency: 'HKD',
    active: true,
    meta_title: '',
    meta_description: '',
    meta_keywords: '',
  };

  get(): Settings {
    return { ...this.settings };
  }

  find<K extends keyof Settings>(key: K): Settings[K] {
    return this.settings[key];
  }

  update(settings: Settings): void {
    this.settings = { ...settings };
  }
}
