# STEP 32 — CLEAN PROJECT BASELINE CHECKPOINT

> Checkpoint-only record. This commit captures the already-existing worktree
> exactly as-is. No features, logic, routes, UI, RBAC, auth, API, migration,
> or data changes were made to produce it.

- Date (UTC): 2026-09-16
- Branch: `master`
- Previous HEAD: `1e0683b` ("feat: save payroll management system progress")
- Environment: local only (`APP_ENV=local`, SQLite `database/database.sqlite`).
  No remote configured, nothing pushed, no deployment performed.

## Test results (re-confirmed at checkpoint)

- Command: `php -d memory_limit=1G vendor/bin/phpunit`
  (direct PHPUnit binary; `php artisan test` spawns a child capped at the
  CLI default 128M and OOMs on this suite — environment limit, not a fault)
- **1213 tests passed, 0 failed (7050 assertions)**
  - Feature suite: 1182/1182
  - Unit suite: 31/31
- Tests execute against SQLite `:memory:` (forced in `phpunit.xml`), so the
  local development database file was never touched by the suite.

## Migrations

- `php artisan migrate:status`: **all 32 migrations Ran** (batches 1–8), none
  pending, no tracked migration file modified.
- 12 migration files are new in this baseline (untracked additions, now
  committed): reimbursements processing fields, reimbursement events,
  benefits module tables, analytics predictions + actions, notification
  dismissals, workforce syncs, 2FA challenges, workforce references on
  employees/leave_requests, three-role RBAC simplification, Sanctum personal
  access tokens.

## Local development database (retained untouched)

`database/database.sqlite` (1,363,968 bytes, git-ignored) — read-only counts:

| Table | Rows | Table | Rows |
|---|---|---|---|
| users | 20 | claims | 16 |
| roles | 3 | reimbursements | 4 |
| permissions | 34 | benefit_enrollments | 12 |
| employees | 18 | benefit_plans | 1 |
| attendance_records | 43 | leave_requests | 15 |
| payroll_periods | 2 | leave_types | 5 |
| payroll_runs | 2 (both `paid`) | audit_logs | 793 |
| payroll_records | 30 | two_factor_challenges | 31 |
| workforce_syncs | 96 | personal_access_tokens | 21 |
| analytics_predictions | 0 | migrations | 32 |

Retained per instruction (not cleaned): `EMP-TEST-001` "Test Employee",
`@system.local` seed-style accounts, local Gmail dev accounts. ID gaps
observed (e.g. payroll_runs ids 2–3; users max id 24 over 20 rows) reflect
earlier local development history on this file.

## Worktree captured

- 96 tracked paths modified/deleted (incl. attendance view-only controller,
  three-role RBAC seeder/enum, ESS + Workforce APIs, analytics modules,
  dashboard/payroll/claims/benefits/leave/self-service/notification work).
- ~121 untracked paths added (new modules, migrations, seeders, views,
  routes `api.php`/`ess-api.php`, tests, docs, `.env.production.example`
  template with placeholders only).
- Removed before this checkpoint (prior cleanup): `storage/inspect-rbac.php`,
  `storage/rbac-pre-migration-snapshot.txt`, `.commandcode/`.
- Secret screen before commit: clean — `.env`, `*.sqlite`,
  `.phpunit.result.cache`, `vendor/`, `node_modules/`, logs all git-ignored;
  no API keys/private keys/tokens found; `TestAccountsSeeder` holds only the
  documented dev-only password for local `@system.local` accounts.
- No formatting tools run; no line endings altered.

## Core modules verified (all covered by the passing suite)

Employee Management, Attendance & Timekeeping, Payroll, Salary Computation,
Payslip Generation + QR Verification, Benefits, Claims & Reimbursements,
Leave ↔ Workforce sync, ESS (web + token API), Workforce API, Authentication
+ 2FA, RBAC (admin/manager/employee), Dashboard, HR Analytics, Reports &
exports, Notifications, Audit Trail, Navigation (no dead links).

## Warnings / known notes

1. Full suite requires `memory_limit >= 1G` for the PHP process.
2. Worktree-vs-HEAD diff is large (one checkpoint commit by design); future
   steps should commit incrementally.
3. Pint reports repo-wide CRLF→LF noise on Windows checkouts — cosmetic,
   intentionally not normalized here.

## Starting point for the NEW PLAN

- This commit **is** the clean baseline. Next development step starts from
  its hash (recorded in the commit created alongside this report).
- Suggested first actions for the new plan: define scope/steps, then
  implement incrementally with per-step tests and commits.
