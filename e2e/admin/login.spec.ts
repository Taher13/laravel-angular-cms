import { envelopes, expect, json, readToken, test, TOKEN } from './fixtures';

test.describe('login flow', () => {
  test('posts credentials, stores token from {"result":{...}} envelope, lands on dashboard', async ({ page, api }) => {
    api.on('POST', '/api/admin/auth/login', (route) => json(route, 200, envelopes.action({ token: TOKEN })));

    await page.goto('/login');
    await page.getByPlaceholder('Email').fill('admin@example.com');
    await page.getByPlaceholder('Password').fill('password123');
    const loginReq = page.waitForRequest('**/api/admin/auth/login');
    await page.getByRole('button', { name: 'Login' }).click();

    expect((await loginReq).postDataJSON()).toEqual({ email: 'admin@example.com', password: 'password123' });
    await expect(page).toHaveURL('/');
    await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();
    await expect(page.getByTestId('user-name')).toHaveText('Super Admin');
    expect(await readToken(page)).toBe(TOKEN);
  });

  test('shows application error message on bad credentials and stores no token', async ({ page, api }) => {
    api.on('POST', '/api/admin/auth/login', (route) =>
      json(route, 401, envelopes.appError(10001, 'Email/Password is incorrect')),
    );

    await page.goto('/login');
    await page.getByPlaceholder('Email').fill('admin@example.com');
    await page.getByPlaceholder('Password').fill('wrongpass1');
    await page.getByRole('button', { name: 'Login' }).click();

    await expect(page.getByRole('alert')).toHaveText('Email/Password is incorrect');
    await expect(page).toHaveURL('/login');
    expect(await readToken(page)).toBeNull();
  });

  test('login button is disabled until the form is valid', async ({ page }) => {
    await page.goto('/login');
    const button = page.getByRole('button', { name: 'Login' });
    await expect(button).toBeDisabled();
    await page.getByPlaceholder('Email').fill('admin@example.com');
    await page.getByPlaceholder('Password').fill('password123');
    await expect(button).toBeEnabled();
  });

  test('logout calls the API, clears the token and returns to login', async ({ page, api }) => {
    api
      .on('POST', '/api/admin/auth/login', (route) => json(route, 200, envelopes.action({ token: TOKEN })))
      .on('POST', '/api/admin/auth/logout', (route) => json(route, 200, envelopes.action()));

    await page.goto('/login');
    await page.getByPlaceholder('Email').fill('admin@example.com');
    await page.getByPlaceholder('Password').fill('password123');
    await page.getByRole('button', { name: 'Login' }).click();
    await expect(page).toHaveURL('/');

    const logoutReq = page.waitForRequest('**/api/admin/auth/logout');
    await page.getByRole('button', { name: 'Logout' }).click();
    expect((await logoutReq).headers()['authorization']).toBe(`Bearer ${TOKEN}`);
    await expect(page).toHaveURL('/login');
    expect(await readToken(page)).toBeNull();
  });
});
