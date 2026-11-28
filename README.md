# Payroll Management & Benefits System

**The Payroll Management & Benefits System is currently under controlled development.**

**CURRENT PROJECT:** Payroll Management & Benefits System (rebuilt Laravel application).
**LEGACY PROJECT:** Legacy Payroll Management System — untouched at `C:\xampp\htdocs\payroll&management`.

> STATUS: STEP 04 COMPLETE — SECURE AUTHENTICATION, RBAC & SESSION SECURITY. The legacy system
> remains untouched at `C:\xampp\htdocs\payroll&management` (verified backup under
> `C:\PayrollManagement_Backups\`). Laravel-native session authentication, role/permission
> authorization, user management, account lockout, forced password change, session timeouts
> and audit logging are implemented. See `docs/00_REBUILD_STATUS.md` and
> `docs/11_AUTH_AND_RBAC.md`.

---

## Technology Stack

| Layer | Technology |
|---|---|
| Backend framework | Laravel (PHP 8.3+) |
| Language | PHP |
| Database | PostgreSQL |
| Database provider | Supabase PostgreSQL (via environment variables) |
| Frontend | Laravel Blade |
| Styling | Tailwind CSS v4 (built with Vite) |
| JavaScript | Vanilla JS where sufficient |
| Charts | Chart.js (planned — analytics phase only, not loaded yet) |
| Package manager | Composer / npm |
| Source control | Git (local only — no remote configured) |

The application does **not** depend on XAMPP and is deployable online.

## Module Overview (directories prepared — no functionality yet)

| Module | Path | Future scope |
|---|---|---|
| Employees | `app/Modules/Employees` | Employee information |
| Attendance | `app/Modules/Attendance` | Attendance and timekeeping |
| Payroll | `app/Modules/Payroll` | Salary computation, payslips, periods, runs, records, payroll reports |
| Compensation | `app/Modules/Compensation` | Salary structure/adjustment, bonuses, incentives, compensation reports |
| Claims | `app/Modules/Claims` | Claim submission, verification, approval, reimbursement, history |
| Benefits | `app/Modules/Benefits` | HMO enrollment, benefits registration/eligibility/monitoring/reports |
| Analytics | `app/Modules/Analytics` | Payroll summary, compensation/claims/benefits analytics, dashboard reports, Isolation Forest payroll anomaly detection |
| Administration | `app/Modules/Administration` | Users, roles, permissions, audit logs, system settings |
| Dashboard | `app/Modules/Dashboard` | Main dashboard, KPI aggregation, quick actions, pending approvals |

Shared cross-module code goes in `app/Shared` (Actions, Contracts, Enums,
Exceptions, Helpers, Services, Support).

## Local Development Prerequisites

- PHP 8.3+ CLI with: `pdo`, `pdo_pgsql`, `mbstring`, `openssl`, `tokenizer`,
  `xml`, `ctype`, `json`, `fileinfo` (a standalone PHP install is used for this project;
  the legacy XAMPP PHP is never modified)
- Composer 2.x
- Node.js 18+ and npm
- Git
- Visual Studio Code (workspace file: `PayrollManagement.code-workspace`)

## Safe Setup Instructions

```bash
composer install
npm install
```

## Environment Configuration

1. Copy `.env.example` to `.env`
2. Run `php artisan key:generate`
3. Fill in your own PostgreSQL/Supabase values:

```env
DB_CONNECTION=pgsql
DB_HOST=            # your own Supabase/PostgreSQL host
DB_PORT=5432
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
DB_SSLMODE=require  # Supabase requires TLS
```

**Never commit `.env`. It is already ignored by Git. Never put real
credentials in `.env.example`, README files, or documentation.**

Supabase connections require SSL; when connecting to the pooler/direct
endpoints, use the SSL mode required by the endpoint (typically
`sslmode=require`). Session/cache/queue currently use `file`/`sync` drivers
until PostgreSQL is live; switch them to `database` at that point.

## Running the Application

```bash
# Laravel development server (do NOT use Apache/XAMPP for this project)
php artisan serve            # http://127.0.0.1:8000

# Frontend assets
npm run dev                  # Vite dev server with HMR
npm run build                # production build
```

## Testing

```bash
php artisan test             # uses SQLite in-memory (see phpunit.xml)
```

## Status

See `docs/00_REBUILD_STATUS.md` (live status) and
`docs/09_REBUILD_ROADMAP.md` (step-by-step roadmap).

**The Payroll Management & Benefits System is currently under controlled development.**
