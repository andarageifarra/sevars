# SEVARS — Architecture (Phase 0–12)

SEVARS (Sebelas Archive System) — digital document management for SMKN 11 Bandung.
Rebuilt from zero. This document describes the foundation laid in Phase 0.

## Stack

| Layer    | Technology                          |
| -------- | ----------------------------------- |
| Backend  | Laravel ^13.17 |
| Language | PHP ^8.3 |
| Auth     | Laravel Sanctum (installed, Phase 1)|
| Frontend | Vue 3 + Vite                        |
| Router   | vue-router                          |
| State    | Pinia                               |
| HTTP     | Axios (`src/api/` client)           |
| Icons    | Lucide (`lucide-vue-next`)          |
| Database | MariaDB via XAMPP (`db_sevars_asli`)|

## Ports & URLs (local defaults)

- Backend: `http://localhost:8000` (or `127.0.0.1:8000`)
- Frontend dev: `http://localhost:5173`
- API base: `http://localhost:8000/api/v1` (via `VITE_API_BASE_URL`)
- Health check: `GET /api/v1/health` → `{ "status": "ok", ... }`

## Database

- Name: **`db_sevars_asli`** (MySQL/MariaDB, `utf8mb4_unicode_ci`)
- Host: `127.0.0.1:3306`, user `root`, empty password (XAMPP local default)
- Phase 0 state: database exists, **zero tables** (migrations run in Phase 1)
- Untouched legacy databases: `sevars_db`, `sevars_db_backup`, `sevars_db_test`
- Rule: every destructive DB command must first verify the target is exactly `db_sevars_asli`.

## Folder map

```text
D:\SEVARS\
├── backend\                  # Laravel API
│   ├── app\Http\Controllers\Api\V1\   # versioned API controllers (Phase 1+)
│   ├── app\Services\                  # business logic (Phase 1+)
│   ├── app\Policies\                  # authorization (Phase 1+)
│   ├── routes\api.php                 # /api/v1/... (+ /health)
│   └── .env                           # DB=db_sevars_asli
├── frontend\                 # Vue 3 + Vite
│   └── src\
│       ├── api\              # axios client (Phase 2+)
│       ├── assets\tokens.css # design tokens shell (values in Phase 2)
│       ├── components\       # reusable component system (Phase 2+)
│       ├── composables\      # shared composition functions
│       ├── layouts\          # AppShell etc. (Phase 2+)
│       ├── router\           # vue-router (Phase 2+)
│       ├── stores\           # Pinia stores
│       └── views\            # pages (Phase 3+)
└── docs\
    └── ARCHITECTURE.md       # this file
```

## Conventions

- API versioning: all endpoints under `/api/v1`.
- Frontend never hardcodes absolute API URLs; only `VITE_API_BASE_URL`.
- One global design system (`tokens.css`): blue primary, navy/slate neutrals,
  green/amber/red/cyan semantics. No purple primary. No emoji (Lucide only).
- Responsive from the start: 1440 / 1280 / 1024 / 768 / 430 / 390 / 360.
- Backend authorization (middleware/policy/gate) is the security boundary;
  frontend guards are UX only.
- No fake APIs, statistics, notifications, workflows, or permissions.

## Phase log

- **phase-0**: project setup + architecture (this foundation).
- **phase-1**: database foundation + authentication + authorization.
  Tables: `roles`, `users` (+ framework/Sanctum defaults). Exactly 3 roles
  (`admin`, `staf_tu`, `kepala_sekolah`). Registration creates `pending`
  accounts; only admins approve (`PATCH /api/v1/users/{user}/approve`).
  Auth endpoints: `POST /register`, `POST /login`, `GET /me`,
  `POST /logout`, `POST /logout-all`. Backend authorization via `role`
  middleware + `UserPolicy` + gates (`manage-users`, `approve-users`, `role`).
  Seed: 3 roles + 4 SMKN 11 dev accounts (see `UserSeeder`).
- **phase-2**: global design system + responsive app shell.
  Tokens: `frontend/src/assets/tokens.css` (brand blue, navy/slate sidebar,
  semantic green/amber/red/cyan; type, spacing, radius, shadow, transition
  scales). Base layer: `src/style.css`. Components: `src/components/`
  (Button, IconButton, Input, Select, Textarea, SearchInput, StatusBadge,
  DataTable + MobileDataCard, Pagination, Modal, ConfirmDialog, EmptyState,
  Skeleton, Toast, Dropdown, Tabs, Tooltip, FileUploader, DocumentPreview,
  WorkflowStepper, StatCard, PageHeader). Shell: `src/layouts/` (dark navy
  sidebar + topbar + content, max 75rem). Sidebar: drawer <768px, icon rail
  768–1023px, collapsible full rail ≥1024px; role-filtered nav (same 3 roles).
  Router: `/login` placeholder, `/app/*` guarded placeholders, internal
  `/app/preview` component showcase. API: axios client on
  `VITE_API_BASE_URL` + Pinia auth store wired to Phase 1 tokens.
- **phase-3**: public landing + real login + real registration.
  `/` is the SEVARS landing (hero with document-workflow visual, app
  preview mock labeled as illustration, incoming/outgoing flows, 10
  features incl. exact term "Internal Signature (Demo)", 3 roles, school
  identity, CTA, minimal footer). `/login` and `/register` share
  `AuthLayout` and call the Phase 1 API (login honors pending/suspended/
  rejected states; registration is Staf TU only, pending, no auto-login,
  with approval notice + success state). Guards: `/app/*` requires auth,
  `/login` + `/register` are guest-only — no loops.
- **phase-4**: authenticated role-aware dashboard (`/app/dashboard`).
  Real data only: account summary from `GET /me`; admin sees live user
  totals + pending-approval queue (`GET /users`, `?status=pending`) with
  working approve/reject actions (ConfirmDialog + toast, Phase 1 API).
  Staf TU and Kepala Sekolah see honest empty states for Phase 5+
  document modules plus quick links to existing routes. No fake counts,
  no activity log invented. Service layer: `src/api/users.js`.
- **phase-5**: surat masuk + disposisi (Pencatatan → Disposisi → Proses).
  Tables: `incoming_letters` (unique registration_number, letter meta,
  priority, system-managed status, private file metadata, created_by) +
  `dispositions` (letter FK cascade, from/to users, instruction, note,
  forward-only pending → in_progress → completed). Statuses advance
  automatically via disposition events; archive transitions are Phase 8+.
  Files: validated (pdf/doc/docx/jpg/png, 10 MB), hashed storage names
  on the private disk, authorized download only. Policies:
  Staf TU manages letters/dispositions, Admin oversight view-only,
  Kepala scoped to own dispositions. Endpoints under `/api/v1`
  (incoming-letters CRUD + file, nested dispositions, respond, recipients).
  UI: `/app/surat-masuk` list (search/filter/sort/paginate, table →
  cards), form (create/edit + upload), detail (metadata, PDF blob
  preview, download, full disposition workflow UI).
- **phase-6**: template surat + surat keluar + review workspace
  (Template → Draft → Review; Approval/Issue/Signature/Arsip: Phase 7+).
  Tables: `letter_templates` (name, category, type, body, extracted
  {{placeholders}}, status) + `outgoing_letters` (registration/letter
  numbers, subject, content snapshot, placeholder values, template
  snapshot, priority, 8-state status, audit timestamps) +
  `outgoing_letter_reviews` (append-only history). Snapshot rule enforced
  by design: template edits/deletes never touch existing letters.
  Placeholders substituted server-side; unknown keys rejected. Policies:
  Staf TU drafts/manages, Admin + Staf TU peer-review (never own draft),
  Kepala sees post-review letters (Phase 7 queue-ready). Endpoints under
  `/api/v1` (templates CRUD, letters CRUD + submit + review). UI:
  `/app/template-surat` registry with editor + live preview,
  `/app/surat-keluar` list, form (template picker + dynamic placeholder
  inputs + preview), detail as review workspace (paper pane + stepper +
  metadata/actions panel + review history).
- **phase-7**: approval + Internal Signature (Demo) + QR verification.
  Tables: `outgoing_letter_approvals` (append-only), `signatures`
  (letter/signer, sequential/parallel mode, order, pending/signed,
  payload hash, signed_at), `qr_verifications` (unique code, active
  only after full signing, scan count) + `signing_mode` on letters.
  Flow: reviewed →(kepala approve/reject, note required)→ approved →
  (staf issue: official number)→ issued →(staf initiates signing)→
  signers sign (sequential turn-taking enforced)→ signed + QR active.
  QR: SVG via simple-qrcode, public `GET /verify/{code}` (unguessable
  code is the credential; scans counted when active). UI: approval
  panel + confirms on detail, issue modal, signing panel with turn
  awareness + initiate modal, QR panel (svg, code, copy, verify link),
  dashboard approval queue (kepala) + my-signatures (all roles),
  public `/verifikasi/:code` page (valid/inactive/unknown states).
- **phase-8**: arsip + kategori + klasifikasi + retensi.
  Tables: `categories` (unique name/code), `classification_codes`
  (unique code), `retentions` (name, classification link, active +
  inactive years, status), `archives` (polymorphic letter link unique,
  category/classification/retention links null-on-delete, snapshotted
  schedule years, archived_at, computed expires_at, notes, archiver).
  Archive phases are date-driven (Aktif/Inaktif/Kedaluwarsa) with
  cross-DB SQL (MySQL + SQLite). Archiving is terminal: staf-only,
  incoming from disposed/in_progress, outgoing from signed; letters
  freeze; double-archive rejected; inactive rules unusable. Schedule
  changes and master deletes never rewrite archive history (snapshot
  + null-on-delete, orphan-safe model hooks). Kepala sees only own
  archives. Endpoints under `/api/v1` (masters CRUD, archives
  list/show with phase/type/category/classification/search filters,
  letter archive actions). UI: `/app/arsip` tabbed workspace (archive
  registry + master-data tabs for admin/staf), `/app/arsip/:id`
  detail, shared archive modal on both letter detail pages.
- **phase-9**: reports + Excel export (no schema changes).
  Role-aware `GET /reports/summary` (admin system, staf operational,
  kepala approval-only) + `GET /reports/monthly` (clamped 1–12, id-ID
  labels) from real aggregates; shared `visibleTo` scopes on letters.
  Excel via PhpSpreadsheet (`.xlsx` stream, Indonesian labels, frozen
  header, chunked queries): incoming + outgoing exports honoring the
  same visibility/filters as listings. UI: `/app/laporan` with
  role-shaped StatCards, Chart.js monthly bar + status doughnut
  (vue-chartjs, lazy chunk), export panel with status filter.
- **phase-10**: users + activity logs + backup + settings + profile.
  Table: `activity_logs` (actor nullable FK, action, morph subject,
  description, IP). Best-effort `ActivityLogger` (never breaks the
  action; explicit actor for guest flows) instrumented across auth,
  users, letters, dispositions, templates, signing, masters, backups.
  Admin-only log registry (search/action filter, `/actions` list).
  Pure-PHP `BackupService` (mysqldump subprocess fails under the dev
  server — WSA 10106; PDO dump is deterministic everywhere):
  timestamped `.sql` in private storage, strict filename allowlist
  (no traversal), admin-only list/create/download/delete. New minimal
  `GET /roles` reference endpoint. UI: `/app/pengguna` (admin CRUD +
  approve/suspend lifecycle, self-protection), `/app/aktivitas`
  (admin audit table), `/app/pengaturan` (admin info + backup),
  `/app/profil` (rounded avatar, self edit + password change),
  sidebar Sistem extended, topbar split Profil/Pengaturan.
- **phase-11**: full responsive optimization (no features).
  Static audit (grids, nowrap, min-widths, touch targets) + headless
  Edge screenshots of 9 routes × 1440/768/390 (35 shots, zero page
  overflow, zero console errors, all inspected). Fixes: workflow
  stepper connectors no longer strike through labels (column layout),
  template editor grid collapses, topbar subtitle hidden ≤480px,
  auth safe-centering (no clipped overflow), icon-rail nav labels,
   larger pagination targets, badge/tooltip overflow guards.
- **phase-12**: final hardening + security + QA (no new features).
  Auth: `EnsureActive` middleware blocks suspended/pending/rejected tokens
  per-request; generic `PATCH /users/{user}` status changes revoke sessions;
  `reject` revokes; `Backup/ActivityLog` add controller-level `Gate`.
  Tokens expire (`SANCTUM_EXPIRATION=720`); throttles: login/register 10/min,
  API 120/min, verify 30/min. Workflow: review/approve/reject/issue/signing
  wrapped in `DB::transaction` + `lockForUpdate`; disposition stepwise
  `pending→in_progress→completed`; QR only from `issued/signed/archived`,
  public verify hides `payload_hash`. Upload: `mimetypes` check, server
  `Storage::mimeType`, sanitized filenames, `remove_file boolean` rule.
  Config: new `config/cors.php` (`FRONTEND_URL`), `.env.example` secure
  defaults (`APP_ENV=production`, `APP_DEBUG=false`), frontend
  `.env.production.example` + `VITE_API_BASE_URL` fallback. Frontend:
  401 redirect, transient-error-safe `fetchUser`, `computed` roles, `myId`
  computed, duplicate-submit guards, `await` refresh + pagination rollback,
  `@clear` search, `watch route.params.id`, 403 page, `design-preview`
  admin-only, QR via `<img>` data-URL (no `v-html` XSS), stepper wraps ≤480px.
  Tests: 109 passed / 511 assertions (`HardeningTest` 8: suspend-block,
  revoke, stepwise, logout-all, QR guards, no hash leak, double-sign).
  Build: `npm run build` PASS. Run: backend `php artisan migrate`
  (`db_sevars_asli`), `php artisan test`; frontend `npm install`, `npm run build`.
  Roles: exactly `admin`, `staf_tu`, `kepala_sekolah`. Storage: private
  `local` disk, hashed names. Signature terminology stays
  "Internal Signature (Demo)".
