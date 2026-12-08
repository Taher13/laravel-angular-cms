# Admin (Angular 17)

Angular 17 standalone rewrite of the AngularJS admin in `../backend/` (see `../MIGRATION.md`).

- API base URL: `/api/admin` (`src/environments/`). `ng serve` proxies `/api` to `http://localhost:8000` (`proxy.conf.json`); change the target to your Laravel host.
- JWT is stored in `localStorage["emcoocms.token"]` (JSON-encoded), the same key/format the AngularJS app uses.

```bash
npm ci
npm start        # http://localhost:4200
npm run build    # dist/admin
```

E2E tests live in `../e2e/` (`cd ../e2e && npm ci && npx playwright install chromium && npm run test:admin`).
