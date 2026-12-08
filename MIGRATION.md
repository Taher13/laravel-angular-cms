# Migration Contract: Laravel 5.1 → 11 / PHP → 8.2 / AngularJS → Angular 17+

This document records the agreed migration contract, invariants, verification gates, and review ownership for modernizing `laravel-angular-cms` from **Laravel 5.1 (PHP 5.5.9+/7.0) + AngularJS 1.4** to **Laravel 11 (PHP 8.2) + Angular 17+**.

---

## 1. Scope & Target Stack

| Layer | Current | Target |
| --- | --- | --- |
| Backend Framework | Laravel `5.1.*` (`api/`) | Laravel 11 |
| PHP Runtime | PHP `>=5.5.9` (tested on 7.0) | PHP `8.2` |
| Admin Frontend | AngularJS `1.4` + AdminLTE (`backend/` → `api/public/assets-backend/`) | Angular `17+` |
| Database | Existing relational schema (13 tables) | **Same database kept in place** |

---

## 2. Hard Invariants

### 2.1 Byte-for-Byte Identical API Responses

All HTTP status codes, JSON envelopes, field names, types, and error shapes produced by the current API must remain **byte-for-byte identical** after migration:

1. **Action / Scalar Envelope (`response()->return($array)` in `api/app/Providers/FractalServiceProvider.php`)**
   - HTTP `200`
   - Shape:
     ```json
     {"result":{"status":true,"...":"..."}}
     ```
   - Used by: `POST /api/admin/slug`, `POST /api/admin/auth/login`, `POST /api/admin/auth/logout`, `POST /api/admin/auth/refresh-token`, all `DELETE` endpoints, and `POST /api/admin/posts/categories/{id}/move`.

2. **Item Envelope (`response()->item($item, $transformer)`)**
   - HTTP `200`
   - Shape:
     ```json
     {"status":true,"result":{"id":1,"...":"..."}}
     ```
   - Used by: `GET /api/admin/me`, all `show`, `store`, and `update` resource endpoints.

3. **Collection Envelope (`response()->collection($collection, $transformer)`)**
   - HTTP `200`
   - Shape:
     ```json
     {"status":true,"result":[{...}]}
     ```
   - Used by: `GET /api/admin/posts/categories`.

4. **Paginated Envelope (`response()->paginator($collection, $transformer)` with `CustomArraySerializer` + `IlluminateSimplePaginatorAdapter`)**
   - HTTP `200`
   - Shape:
     ```json
     {
       "status": true,
       "result": [{...}],
       "meta": {
         "pagination": {
           "count": 1,
           "per_page": 50,
           "current_page": 1,
           "prev_page": null,
           "next_page": null
         }
       }
     }
     ```
   - Used by: `GET /api/admin/media`, `GET /api/admin/media/categories`, `GET /api/admin/posts`, `GET /api/admin/users`, `GET /api/admin/roles`, `GET /api/admin/permissions`.

5. **JWT Middleware & Auth Controller Error Envelope (`api/app/Http/Middleware/UserAuthMiddleware.php` and `api/app/Http/Controllers/Api/Backend/AuthController.php`)**
   - Note: Top-level JSON (not wrapped in `result`):
     ```json
     {"status":false,"status_code":400,"message":"token_not_provided"}
     ```
   - Status/message pairs:
     - Missing token: HTTP `400`, `status_code: 400`, `message: "token_not_provided"`
     - Invalid / blacklisted / wrong-audience token: HTTP `400` or `401` (matching `JWTException::getStatusCode()`), `message: "token_invalid"`
     - Expired token: HTTP `401`, `status_code: 401`, `message: "token_expired"`
     - Unknown subject user: HTTP `404`, `status_code: 404`, `message: "user_not_found"`

6. **Application Exception Envelope (`api/app/Exceptions/Handler.php`, with `APP_DEBUG=false`)**
   - Wrapped in `result`:
     ```json
     {"result":{"status":false,"code":400,"message":"..."}}
     ```
   - Exceptions:
     - `ResourceException` (validation errors): HTTP `400`, `code: 400`
     - `EmailOrPasswordIncorrectException`: HTTP `401`, `code: 10001`, `message: "Email/Password is incorrect"`
     - `UnauthorizedException` (missing `auth.backend` or route permission): HTTP `401`, `code: 401`, `message: "You do not have permission to access."`
     - `NotFoundException`: HTTP `404`, `code: 404`, `message: "Not Found"`
     - `RestrictToChangeOwnerRoleException`: HTTP `400`, `code: 10002`, `message: "You cannot change owner role."`

7. **Timestamps & Media Binary Serving**
   - Model timestamps (`created_at`, `updated_at`, `published_at`) serialize as ISO-8601 strings via `TimestampsFormatTrait` / `PublishedAtTimestampsFormatTrait` (`Carbon::parse($value)->toIso8601String()`).
   - `GET /api/media/{type}/{yearAndMonth}/{day}/{filename}` returns raw file bytes with HTTP `200` and `Content-Type: <media.mime>`, or `NotFoundException` (`404`) when missing.

### 2.2 Existing JWT Token Compatibility

Tokens issued by the Laravel 5.1 app **must continue to authenticate against the Laravel 11 app without forcing users to log in again**:

- **Signing key & algorithm**: Preserve `JWT_SECRET` (default fallback in `api/config/jwt.php`) and `HS256` algorithm.
- **Claims**: Preserve the payload built in `AuthController@postLogin` (lines 50–53):
  - `sub`: integer/string `user.id`
  - `aud`: `'user'` (strictly checked by `UserAuthMiddleware@handle`: `$payload['aud'] == 'user'`, otherwise `token_invalid`)
  - Standard required claims: `iss`, `iat`, `exp`, `nbf`, `sub`, `jti`
  - TTL: `20160` minutes (14 days); refresh TTL: `20160` minutes; blacklist enabled (`JWT_BLACKLIST_ENABLED=true`).
- **Contract verification**: `api/tests/ApiContractTest.php` includes a dedicated test verifying that a JWT issued with the legacy `sub` + `aud='user'` payload and `JWT_SECRET` authenticates protected routes and refreshes cleanly.

### 2.3 Cutover Downtime Budget

- **Maximum allowed downtime: 15 minutes** for the production cutover.
- Because the database schema is unchanged and existing JWTs remain valid across the switch, cutover consists of:
  1. Deploying the new Laravel 11 API and Angular 17+ admin bundle alongside the existing environment using the same `JWT_SECRET` and database credentials.
  2. Switching traffic (load balancer / reverse proxy) with smoke checks against `/api/admin/me` (using an existing pre-cutover JWT) and `/backend/`.
  3. Keeping the previous deployment warm for immediate rollback within the 15-minute window if any contract check fails.

### 2.4 Database Retention (No Data Migration)

- **The existing database is kept in place — no data migration is permitted.**
- The Laravel 11 models, Eloquent relationships, RBAC (replacing `zizaco/entrust`), nested sets (replacing `baum/baum`), and tagging (replacing `rtconner/laravel-tagging`) **must remain 100% compatible with the existing 13 tables and column definitions**:
  - `user` (singular; password bcrypt hashes via `Hash::make`)
  - `role`, `role_user`, `permission`, `permission_role`
  - `post`, `post_category` (`parent_id`, `lft`, `rgt`, `depth`), `post_post_category`
  - `media`, `media_category`
  - `setting`
  - `tagging_tags`, `tagging_tagged`
- Uploaded media files under `api/storage/app/uploads/m/{YYYYMM}/{DD}/{key}` must also remain readable at the same paths.

---

## 3. Verification Gates

Before any migration PR is approved or cutover proceeds:

1. **API Snapshot & Contract Suite (`api/tests/`)**:
   - Every route in `api/app/Http/routes.php` has a contract test comparing HTTP status code and normalized JSON body against recorded baseline snapshots in `api/tests/snapshots/`.
   - Both success and error envelopes (`token_not_provided`, `token_invalid`, `token_expired`, `ResourceException`, `NotFoundException`, `UnauthorizedException`, `RestrictToChangeOwnerRoleException`) must match.
   - The legacy JWT compatibility test must pass.
2. **Editor Capability Parity (`docs/editor-capabilities.md`)**:
   - Every documented capability in `docs/editor-capabilities.md` must be preserved in the Angular 17+ admin UI.
3. **Playwright E2E Suite (`e2e/`)**:
   - All end-to-end browser tests in `e2e/` must pass against the migrated app with zero regressions in auth, token refresh, posts, post categories, media, media categories, users, roles, and settings/language flows.

---

## 4. Reviewers & Sign-Off

| Area | Reviewer | Responsibilities |
| --- | --- | --- |
| **API (Laravel 5.1 → 11 / PHP 8.2)** | **Priya** | Reviews API controllers, transformers, middleware, JWT compatibility, database schema compatibility, and PHPUnit snapshot/contract test results (`api/tests/`). |
| **Admin Frontend (AngularJS → Angular 17+)** | **Marcus** | Reviews Angular 17+ admin UI, editor capability parity against `docs/editor-capabilities.md`, and Playwright E2E test results (`e2e/`). |
