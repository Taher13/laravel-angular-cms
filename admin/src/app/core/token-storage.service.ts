import { Injectable } from '@angular/core';

/**
 * Reads/writes the JWT exactly like the AngularJS app's angular-local-storage
 * config (prefix `emcoocms`, JSON-encoded value), so a token issued to either
 * app is usable by the other on the same origin.
 */
export const TOKEN_STORAGE_KEY = 'emcoocms.token';

@Injectable({ providedIn: 'root' })
export class TokenStorageService {
  get(): string | null {
    const raw = localStorage.getItem(TOKEN_STORAGE_KEY);
    if (!raw || raw === 'null') {
      return null;
    }
    try {
      return JSON.parse(raw);
    } catch {
      return raw;
    }
  }

  set(token: string): void {
    localStorage.setItem(TOKEN_STORAGE_KEY, JSON.stringify(token));
  }

  clear(): void {
    localStorage.removeItem(TOKEN_STORAGE_KEY);
  }
}
