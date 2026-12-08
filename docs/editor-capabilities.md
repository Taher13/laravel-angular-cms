# Admin Editor Capabilities

This document enumerates every capability available to an authenticated editor/administrator in the current AngularJS 1.4 admin application (`backend/src/app/components/`), together with its UI-Router state, client-side permission guard, and server-side permission middleware (`api/app/Http/routes.php`).

It serves as the behavioral baseline for the AngularJS -> Angular 17+ migration (reviewed by **Marcus**) and maps 1-to-1 to the Playwright regression suite in `e2e/`.

---

## 1. Authentication & Session Lifecycle (`components/auth/`)

- **Source:** `backend/src/app/components/auth/{_auth.module.js, auth.service.js, login.controller.js, login.html}`, `backend/src/app/index.js`, `backend/src/app/main/{main.controller.js, header.html}`
- **UI-Router states:** `fullscreen.login` (`/auth/login`), `main.index` (`/`)

| Capability | UI Flow | API Route | Middleware |
| --- | --- | --- | --- |
| Redirect unauthenticated users | Navigating to any protected state when `localStorageService.get('token')` is absent redirects to `/auth/login`. | — | Client-side `$stateChangeStart` / `authenticationService.check()` |
| Admin login | Submit email & password on `/auth/login`; sanitizes credentials, stores `result.token` in `localStorage` (`emcoocms.token`), redirects to `/`. Invalid credentials show an error toast (`result.data.result.message`). | `POST /api/admin/auth/login` | Public |
| Load current user & permissions | On authenticated shell init, fetches current user profile with roles & permissions (`userRestangularModel.can()`, `hasRole()`, `getFullName()`). | `GET /api/admin/me` | `auth.user` |
| Automatic JWT refresh on expiry | HTTP response interceptor (`index.js`) catches `401` with `message === 'token_expired'`, queues pending requests, posts to refresh endpoint with `Authorization: Bearer <token>`, stores the new `data.result.token`, and retries the original request transparently. On refresh failure, clears token and redirects to `/auth/login`. | `POST /api/admin/auth/refresh-token` | Public (parses Bearer token) |
| Invalid/missing token redirect | HTTP response interceptor catches `400` (`token_invalid` / `token_not_provided`) or `404` (`user_not_found`), removes stored token, and redirects to `/auth/login`. | Any `/api/admin/*` | `auth.user` |
| Admin logout | Clicking Sign Out in header calls `authenticationService.logout()`, clears `emcoocms.token`, and redirects to `/auth/login`. | `POST /api/admin/auth/logout` | Public (invalidates Bearer token) |

---

## 2. Posts (`components/post/`)

- **Source:** `backend/src/app/components/post/{_post.module.js, post.list.controller.js, post.list.html, post.form.controller.js, post.form.html, post.service.js}`
- **UI-Router states:**
  - `main.post-list` (`posts`) — requires `posts.index`
  - `main.post-create` (`posts/create`) — requires `posts.store`
  - `main.post-edit` (`posts/:id/edit`) — requires `posts.index` AND `posts.update`

| Capability | UI Flow | API Route | Middleware |
| --- | --- | --- | --- |
| List posts (paginated) | Smart-table server pagination (`limit=15`, `page`, `next`/`prev` buttons). | `GET /api/admin/posts` | `auth.user`, `permission:posts.index` |
| Search & filter posts | Filter by keyword (`search`), published month (`published_at_min`/`published_at_max`), and category (`category_ids[]` with async category lookup). Reset filter clears all criteria. | `GET /api/admin/posts`, `GET /api/admin/posts/categories` | `posts.index`, `posts.categories.index` |
| Generate URL slug from title | Click "Generate Slug" button on post form to slugify `post.title`. | `POST /api/admin/slug` | `auth.user` |
| Create post | Fill title, slug, content, excerpt, status (`published`/`draft`), visibility (`public`/`private`), published date/time, and categories. Supports **Save** (redirects to `/posts/:id/edit`) and **Save & Exit** (redirects to `/posts`). Shows validation errors via `messageService.formError()`. | `POST /api/admin/posts` | `auth.user`, `permission:posts.store` |
| Edit post | Loads existing post (`GET /api/admin/posts/{id}`), resolves assigned categories (`ids[]`), updates fields via **Save** or **Save & Exit**. | `GET /api/admin/posts/{id}`, `PUT /api/admin/posts/{id}` | `posts.index`, `posts.update` |
| Delete post (single) | Delete from post list row or from the edit form; removes item and shows success toast. | `DELETE /api/admin/posts/{id}` | `auth.user`, `permission:posts.destroy` |
| Bulk delete posts | Select multiple rows in post list and click bulk delete; issues parallel `DELETE` requests. | `DELETE /api/admin/posts/{id}` | `auth.user`, `permission:posts.destroy` |

---

## 3. Post Categories (`components/post.category/`)

- **Source:** `backend/src/app/components/post.category/{_post.category.module.js, post.category.list.controller.js, post.category.list.html, post.category.form.controller.js, post.category.form.html, post.category.service.js}`
- **UI-Router states:**
  - `main.post-category-list` (`posts/categories`) — requires `posts.categories.index`
  - `main.post-category-create` (`posts/categories/create`) — requires `posts.categories.store`
  - `main.post-category-edit` (`posts/categories/:id/edit`) — requires `posts.categories.index` AND `posts.categories.update`

| Capability | UI Flow | API Route | Middleware |
| --- | --- | --- | --- |
| View category hierarchy tree | Loads top-level children of root node (`parent_id=1`) in an `angular-ui-tree` nested-set view; expanding a node lazily fetches its children (`parent_id=<id>`). | `GET /api/admin/posts/categories` | `auth.user`, `permission:posts.categories.index` |
| Generate category slug | Click slug generator on category form to slugify `category.name`. | `POST /api/admin/slug` | `auth.user` |
| Create post category | Fill name, slug, description, parent category, and active flag (`1`/`0`). Supports **Save** and **Save & Exit**. | `POST /api/admin/posts/categories` | `auth.user`, `permission:posts.categories.store` |
| Edit post category | Loads category (`GET /api/admin/posts/categories/{id}`) and updates via **Save** or **Save & Exit**. | `GET /api/admin/posts/categories/{id}`, `PUT /api/admin/posts/categories/{id}` | `posts.categories.index`, `posts.categories.update` |
| Drag-and-drop reorder / reparent | Dragging a category node in the tree sends `parent_id`, `prev_id`, and/or `next_id` to update nested-set `lft`/`rgt` bounds. | `POST /api/admin/posts/categories/{id}/move` | `auth.user`, `permission:posts.categories.update` |
| Delete post category | Click delete on a tree node; removes node from tree and displays success toast. | `DELETE /api/admin/posts/categories/{id}` | `auth.user`, `permission:posts.categories.destroy` |

---

## 4. Media Library & Media Categories (`components/media/` & `components/media.category/`)

- **Source:** `backend/src/app/components/media/{_media.module.js, media.list.controller.js, media.list.html, media.service.js}` and `backend/src/app/components/media.category/{_media.category.module.js, media.category.service.js}`
- **UI-Router state:** `main.media-list` (`media`) — requires `media.index`

| Capability | UI Flow | API Route | Middleware |
| --- | --- | --- | --- |
| List & filter media | Paginated media list (`limit=10`), searchable by keyword (`search`) and filterable by media category (`category_ids[]`). | `GET /api/admin/media` | `auth.user`, `permission:media.index` |
| Upload media files | Multi-file upload (`ngFileUpload`) sends `FormData` with `name`, `attachment`, and optional `media_category_id` (if a category filter is active); appends uploaded item(s) to list and shows toast. | `POST /api/admin/media` | `auth.user`, `permission:media.store` |
| Serve public media files | Uploaded media items link to their public URL (`/api/media/{type}/{yearAndMonth}/{day}/{filename}`), serving binary content with optional `width`/`height` resize parameters. | `GET /api/media/{type}/{yearAndMonth}/{day}/{filename}` | Public |
| Inline rename media item | Edit `row.name` inline and click save. | `PUT /api/admin/media/{id}` | `auth.user`, `permission:media.update` |
| Bulk move media to category | Select media rows, choose target category, and click move; issues `PUT /api/admin/media/{id}` with `media_category_id`. | `PUT /api/admin/media/{id}` | `auth.user`, `permission:media.update` |
| Delete media (single & bulk) | Delete one media item or bulk-delete selected rows. | `DELETE /api/admin/media/{id}` | `auth.user`, `permission:media.destroy` |
| List media categories | Loads all media categories for the sidebar/filter and bulk-move selector. | `GET /api/admin/media/categories` | `auth.user`, `permission:media.categories.index` |
| Create media category | Submit new category name inline on the media page; appends category to the list. | `POST /api/admin/media/categories` | `auth.user`, `permission:media.categories.store` |
| Update media category | Supported by `mediaCategoryService.update(id, data)` and API route. | `PUT /api/admin/media/categories/{id}` | `auth.user`, `permission:media.categories.update` |
| Delete media category | Click remove on the currently selected media category; reloads media state. | `DELETE /api/admin/media/categories/{id}` | `auth.user`, `permission:media.categories.destroy` |

---

## 5. Users, Roles & Permissions (`components/user/`)

- **Source:** `backend/src/app/components/user/{_user.module.js, user.list.controller.js, user.list.html, user.form.controller.js, user.form.html, user.service.js, role.list.controller.js, role.list.html, role.service.js, permission.service.js}`
- **UI-Router states:**
  - `main.user-list` (`users`) — requires `users.index`
  - `main.user-create` (`users/create`) — requires `users.store`
  - `main.user-edit` (`users/:id/edit`) — requires `users.index` AND `users.update`
  - `main.role-list` (`roles`) — requires `roles.index`

| Capability | UI Flow | API Route | Middleware |
| --- | --- | --- | --- |
| List & filter users | Paginated user table (`limit=15`) with keyword search (`search`), created-at month filter (`created_at_min`/`created_at_max`), and role filter (`role_ids[]`). | `GET /api/admin/users` | `auth.user`, `permission:users.index` |
| Create user | Fill firstname, lastname, email, password, active toggle, and assign roles (searched via `GET /api/admin/roles?search=...`). Supports **Save** (goes to edit) and **Save & Exit** (goes to list). | `POST /api/admin/users` | `auth.user`, `permission:users.store` |
| Edit user | Load user (`GET /api/admin/users/{id}`), update profile fields, active status, optional password, and assigned roles. | `GET /api/admin/users/{id}`, `PUT /api/admin/users/{id}` | `users.index`, `users.update` |
| Delete user (single & bulk) | Delete from list row, bulk-delete selected rows, or delete from edit form. | `DELETE /api/admin/users/{id}` | `auth.user`, `permission:users.destroy` |
| List roles & permissions | Paginated role table (`limit=15`) with search; filters out the protected `owner` role from editing. Loads all permissions (`GET /api/admin/permissions`) for role assignment checkboxes/selectors. | `GET /api/admin/roles`, `GET /api/admin/permissions` | `roles.index`, `roles.index` |
| Create role (inline) | Click Add Role to append an editable row, enter name and select permission IDs, and click Save. | `POST /api/admin/roles` | `auth.user`, `permission:roles.store` |
| Update role (inline) | Modify role name or assigned permission IDs inline and click Save. Attempting to modify the `owner` role returns HTTP 400 (`You cannot change owner role.`). | `PUT /api/admin/roles/{id}` | `auth.user`, `permission:roles.update` |
| Delete role | Delete a non-owner role row (or discard an unsaved new row). | `DELETE /api/admin/roles/{id}` | `auth.user`, `permission:roles.destroy` |

---

## 6. Settings (`components/setting/`)

- **Source:** `backend/src/app/components/setting/{_setting.module.js, setting.service.js}`
- **Current behavior:**
  - `settingService` is an in-memory client-side configuration store initialized with default settings (`store_name`, `store_email`, `timezone: 'Asia/Hong_Kong'`, `currency: 'HKD'`, `active: true`, metadata fields), exposing `settingService.get()` and `settingService.find(key)`.
  - There is currently no `/api/admin/settings` HTTP route or dedicated settings UI page in `routes.php` or `_setting.module.js` (although the database has a `setting` table seeded by `SettingTableSeeder` with `timezone`, `default_language`, `title`, and `description`).
  - **Migration requirement:** Preserve `settingService` default timezone behavior (`Asia/Hong_Kong`) and date/time conversions (`angularMomentConfig.timezone` -> UTC) used in post and user filters/forms.

---

## 7. Language & Internationalization (`components/language/`)

- **Source:** `backend/src/app/components/language/{_language.module.js, language.service.js}`, `backend/src/app/main/{header.html, main.controller.js}`
- **Current behavior:**
  - `languageService.setCurrentLanguage(languageCode)` switches the active `angular-translate` locale (`$translate.use(languageCode)`), updates `amMoment.changeLocale(languageCode)`, and refreshes the current UI-Router state (`$state.go('.')`).
  - Header language selector allows editors to switch the UI between supported locales (`en-us`, `zh-cn`, `zh-hk`) without reloading the page.
  - Page titles (`$rootScope.meta.pageTitle`) and toast notifications are resolved through `$translate`.

---

## 8. Complete Permission Middleware Matrix (`api/app/Http/routes.php`)

Every admin endpoint under `/api/admin` (except `auth/login`, `auth/logout`, and `auth/refresh-token`) requires `auth.user`. Resource routes additionally enforce Entrust permissions via `permission:<name>`:

| Permission Name | API Route(s) | Sidebar / UI Guard |
| --- | --- | --- |
| `media.index` | `GET /api/admin/media`, `GET /api/admin/media/{id}` | Sidebar Media menu; `main.media-list` resolve |
| `media.store` | `POST /api/admin/media` | Media upload dropzone/button |
| `media.update` | `PUT /api/admin/media/{id}` | Inline rename & bulk move |
| `media.destroy` | `DELETE /api/admin/media/{id}` | Single & bulk media delete |
| `media.categories.index` | `GET /api/admin/media/categories`, `GET /api/admin/media/categories/{id}` | Media category filter list |
| `media.categories.store` | `POST /api/admin/media/categories` | Inline add media category form |
| `media.categories.update` | `PUT /api/admin/media/categories/{id}` | `mediaCategoryService.update()` |
| `media.categories.destroy` | `DELETE /api/admin/media/categories/{id}` | Remove selected media category button |
| `posts.index` | `GET /api/admin/posts`, `GET /api/admin/posts/{id}` | Sidebar Posts menu; `main.post-list` & `main.post-edit` resolves |
| `posts.store` | `POST /api/admin/posts` | Sidebar New Post link; `main.post-create` resolve |
| `posts.update` | `PUT /api/admin/posts/{id}` | `main.post-edit` resolve (`posts.index` + `posts.update`) |
| `posts.destroy` | `DELETE /api/admin/posts/{id}` | Post list & form delete actions |
| `posts.categories.index` | `GET /api/admin/posts/categories`, `GET /api/admin/posts/categories/{id}` | Sidebar Categories link; `main.post-category-list` & `main.post-category-edit` resolves |
| `posts.categories.store` | `POST /api/admin/posts/categories` | `main.post-category-create` resolve |
| `posts.categories.update` | `PUT /api/admin/posts/categories/{id}`, `POST /api/admin/posts/categories/{id}/move` | `main.post-category-edit` resolve & drag-and-drop tree move |
| `posts.categories.destroy` | `DELETE /api/admin/posts/categories/{id}` | Category tree delete button |
| `users.index` | `GET /api/admin/users`, `GET /api/admin/users/{id}` | Sidebar Users menu; `main.user-list` & `main.user-edit` resolves |
| `users.store` | `POST /api/admin/users` | Sidebar Add User link; `main.user-create` resolve |
| `users.update` | `PUT /api/admin/users/{id}` | `main.user-edit` resolve (`users.index` + `users.update`) |
| `users.destroy` | `DELETE /api/admin/users/{id}` | User list & form delete actions |
| `roles.index` | `GET /api/admin/roles`, `GET /api/admin/roles/{id}`, `GET /api/admin/permissions`, `GET /api/admin/permissions/{id}` | Sidebar Roles link; `main.role-list` resolve |
| `roles.store` | `POST /api/admin/roles` | Role list inline add & save |
| `roles.update` | `PUT /api/admin/roles/{id}` | Role list inline edit & save |
| `roles.destroy` | `DELETE /api/admin/roles/{id}` | Role list delete action |
