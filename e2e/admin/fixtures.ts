import { Page, Request, Route, test as base, expect } from '@playwright/test';

/**
 * API stubs mirroring the Laravel 5.1 envelopes recorded in MIGRATION.md §2.1.
 * No live Laravel backend is required: every `/api/**` call is intercepted and
 * unhandled calls fail the test.
 */

export const TOKEN_KEY = 'emcoocms.token';
export const TOKEN = 'header.eyJzdWIiOjEsImF1ZCI6InVzZXIifQ.signature';
export const REFRESHED_TOKEN = 'header.eyJzdWIiOjEsImF1ZCI6InVzZXIiLCJyIjoxfQ.signature';

export const ME = {
  id: 1,
  email: 'admin@example.com',
  lastname: 'Admin',
  firstname: 'Super',
  phone: null,
  active: true,
  ip: null,
  timezone: 'Asia/Hong_Kong',
  last_login_at: null,
  created_at: '2015-06-13T15:17:10+00:00',
  updated_at: '2015-06-13T15:17:10+00:00',
};

export const envelopes = {
  action: (data: Record<string, unknown> = {}) => ({ result: { status: true, ...data } }),
  item: (data: unknown) => ({ status: true, result: data }),
  jwtError: (status: number, message: string) => ({ status: false, status_code: status, message }),
  appError: (code: number, message: string) => ({ result: { status: false, code, message } }),
};

export type ApiHandler = (route: Route, request: Request) => Promise<void> | void;

export const json = (route: Route, status: number, body: unknown) =>
  route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

export class ApiMock {
  readonly calls: Request[] = [];
  readonly unhandled: string[] = [];
  private readonly handlers = new Map<string, ApiHandler>();

  constructor(page: Page) {
    page.route('**/api/**', async (route, request) => {
      this.calls.push(request);
      const path = new URL(request.url()).pathname;
      const handler = this.handlers.get(`${request.method()} ${path}`);
      if (!handler) {
        this.unhandled.push(`${request.method()} ${path}`);
        return json(route, 500, { error: 'unmocked' });
      }
      return handler(route, request);
    });
    this.on('GET', '/api/admin/me', (route) => json(route, 200, envelopes.item(ME)));
  }

  on(method: string, path: string, handler: ApiHandler): this {
    this.handlers.set(`${method} ${path}`, handler);
    return this;
  }

  callsTo(method: string, path: string): Request[] {
    return this.calls.filter((r) => r.method() === method && new URL(r.url()).pathname === path);
  }
}

export async function seedToken(page: Page, token: string = TOKEN) {
  await page.addInitScript(
    ([key, value]) => {
      if (!sessionStorage.getItem('__seeded')) {
        localStorage.setItem(key, JSON.stringify(value));
        sessionStorage.setItem('__seeded', '1');
      }
    },
    [TOKEN_KEY, token],
  );
}

export const readToken = (page: Page) =>
  page.evaluate((key) => {
    const raw = localStorage.getItem(key);
    return raw === null ? null : JSON.parse(raw);
  }, TOKEN_KEY);

export const test = base.extend<{ api: ApiMock }>({
  api: async ({ page }, use) => {
    const api = new ApiMock(page);
    await use(api);
    expect(api.unhandled, 'unmocked API calls').toEqual([]);
  },
});

export { expect };
