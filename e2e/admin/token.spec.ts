import { envelopes, expect, json, ME, readToken, REFRESHED_TOKEN, seedToken, test, TOKEN } from './fixtures';

test.describe('token handling (HTTP interceptor)', () => {
  test('attaches Authorization: Bearer <token> to API calls', async ({ page, api }) => {
    await seedToken(page);
    const meReq = page.waitForRequest('**/api/admin/me');
    await page.goto('/');
    expect((await meReq).headers()['authorization']).toBe(`Bearer ${TOKEN}`);
    await expect(page.getByTestId('user-name')).toHaveText('Super Admin');
  });

  test('does not attach Authorization to non-API requests', async ({ page, api }) => {
    await seedToken(page);
    const docReq = page.waitForRequest((r) => r.url().endsWith('/main.js') || r.url().includes('/main-'));
    await page.goto('/');
    expect((await docReq).headers()['authorization']).toBeUndefined();
  });

  test('on 401 token_expired refreshes once and retries with the new token', async ({ page, api }) => {
    await seedToken(page);
    api
      .on('GET', '/api/admin/me', (route, request) =>
        request.headers()['authorization'] === `Bearer ${REFRESHED_TOKEN}`
          ? json(route, 200, envelopes.item(ME))
          : json(route, 401, envelopes.jwtError(401, 'token_expired')),
      )
      .on('POST', '/api/admin/auth/refresh-token', (route) =>
        json(route, 200, envelopes.action({ token: REFRESHED_TOKEN })),
      );

    await page.goto('/');
    await expect(page.getByTestId('user-name')).toHaveText('Super Admin');

    const refresh = api.callsTo('POST', '/api/admin/auth/refresh-token');
    expect(refresh).toHaveLength(1);
    expect(refresh[0].headers()['authorization']).toBe(`Bearer ${TOKEN}`);
    const me = api.callsTo('GET', '/api/admin/me').map((r) => r.headers()['authorization']);
    expect(me).toEqual([`Bearer ${TOKEN}`, `Bearer ${REFRESHED_TOKEN}`]);
    expect(await readToken(page)).toBe(REFRESHED_TOKEN);
    await expect(page).toHaveURL('/');
  });

  test('retries only once if the retried request is still expired', async ({ page, api }) => {
    await seedToken(page);
    api
      .on('GET', '/api/admin/me', (route) => json(route, 401, envelopes.jwtError(401, 'token_expired')))
      .on('POST', '/api/admin/auth/refresh-token', (route) =>
        json(route, 200, envelopes.action({ token: REFRESHED_TOKEN })),
      );

    await page.goto('/');
    await expect.poll(() => api.callsTo('GET', '/api/admin/me').length).toBe(2);
    await page.waitForTimeout(300);
    expect(api.callsTo('GET', '/api/admin/me')).toHaveLength(2);
    expect(api.callsTo('POST', '/api/admin/auth/refresh-token')).toHaveLength(1);
  });

  test('on refresh failure clears the token and redirects to login', async ({ page, api }) => {
    await seedToken(page);
    api
      .on('GET', '/api/admin/me', (route) => json(route, 401, envelopes.jwtError(401, 'token_expired')))
      .on('POST', '/api/admin/auth/refresh-token', (route) =>
        json(route, 400, envelopes.jwtError(400, 'token_invalid')),
      );

    await page.goto('/');
    await expect(page).toHaveURL('/login');
    expect(await readToken(page)).toBeNull();
  });

  for (const status of [400, 401]) {
    test(`on ${status} token_invalid clears the token and redirects to login without refreshing`, async ({
      page,
      api,
    }) => {
      await seedToken(page);
      api.on('GET', '/api/admin/me', (route) => json(route, status, envelopes.jwtError(status, 'token_invalid')));

      await page.goto('/');
      await expect(page).toHaveURL('/login');
      expect(await readToken(page)).toBeNull();
      expect(api.callsTo('POST', '/api/admin/auth/refresh-token')).toHaveLength(0);
    });
  }
});
