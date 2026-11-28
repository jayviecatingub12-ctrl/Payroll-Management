# PRE-ORAL DEFENSE REVIEWER — Payroll Management & Benefits System

> This is a study guide for the pre-oral defense. Read from top to bottom. Focus most on Sections 1, 4, 5, 6, and 7.

---

## 1. 30-SECOND OPENING SCRIPT

Memorize and say this at the start of the defense:

> "Our system is the Payroll Management and Benefits System. It is a web-based application that manages employee records, attendance, payroll computation, payslips, benefits and HMO, claims and reimbursement, and HR reports in one place.
>
> It solves the problems of manual payroll processing, which is prone to errors, has no approval control, no audit trail, and no reliable history.
>
> Our two special features are, first, Integrated Compensation Planning, which analyzes salary-band positioning, budgets, and hypothetical planning scenarios without changing actual payroll. Second, the Gemini AI Assistant, which is a read-only advisory chatbot that explains authorized system summaries only.
>
> The basic flow is: Employees to Attendance to Payroll Period to Payroll Run from Draft to Calculated to Approved to Finalized to Paid, then to Payslip with QR verification."

Purpose in one sentence: The system provides accurate, controlled, and auditable payroll with transparent planning and safe AI explanation.

---

## 2. SYSTEM OVERVIEW

### What the system does

The system centralizes HR and payroll work. It stores employee records, records attendance, computes payroll through a controlled approval process, generates verifiable payslips and reports, processes claims and benefits, supports compensation planning, detects unusual payroll patterns, and provides an AI assistant that explains system information.

### Who uses it

There are three roles. Each role sees only what it is authorized to see.

**Admin:**
- System administrator or HR administrator.
- Full access to all modules.
- Manages users, roles, employees, payroll, compensation, claims, benefits, analytics, audit logs, and system monitoring.

**Manager:**
- Supervisor or approver.
- Views team operations and pending work.
- Approves or rejects attendance, claims, and payroll runs according to granted permissions.
- Uses compensation planning, analytics, and the Manager Decision Center.

**Employee:**
- Regular employee with a linked account.
- Uses self-service pages only.
- Views own payroll, payslips, attendance, claims, benefits, leave, and notifications.
- Cannot view records of other employees.

### Main technology stack

| Area | Technology |
|---|---|
| Backend framework | Laravel 13, PHP 8.3 and above |
| Frontend | Laravel Blade, Tailwind CSS version 4 built with Vite, Vanilla JavaScript |
| Database | PostgreSQL through Supabase in production; SQLite for local development and automated tests |
| Authentication | Laravel session authentication |
| AI | Google Gemini model gemini-3.5-flash through REST generateContent, using Laravel HTTP client, no AI SDK |
| Machine learning | PHP-native Isolation Forest for payroll anomaly detection, no separate Python service |
| Documents and exports | PDF through laravel-dompdf, Excel export, CSV export, QR code through endroid/qr-code |
| Mobile or API access | Laravel Sanctum token API for employee self-service |
| Tests | PHPUnit |

### Database

The database contains domain tables for employees, employment history, compensation, attendance, payroll periods, payroll runs, payroll records and details, claims and reimbursement, benefits and HMO, leave, loans, audit logs, sync logs, and analytics ledgers, plus framework tables for users, roles, permissions, and sessions.

Production uses PostgreSQL. Local development and tests use SQLite. Business data is empty by design after migration. Only system configuration such as roles and permissions is seeded.

### Backend and frontend

The backend is Laravel. It contains modules under `app/Modules`, shared services under `app/Shared`, models, policies, requests, and services. The frontend is server-rendered Blade with Tailwind CSS. There is no separate frontend framework. JavaScript is minimal and used only where needed.

---

## 3. MODULE REVIEWER

### 3.1 Dashboard

- What it does: Shows key numbers, pending approvals, and quick links after login.
- Why it is important: It gives an immediate overview and guides the user to required actions.
- Data it handles: Headcount, payroll totals, pending attendance, pending claims, pending runs.
- Connects to: All modules. It only displays aggregates and links to module pages.

### 3.2 Employee Management

- What it does: Stores the official employee master records and profile views.
- Why it is important: All payroll, attendance, claims, and benefits depend on correct employee data.
- Data it handles: Employee number, name, department, position, employment type, status, hire and separation dates, personal information.
- Connects to: Employment lifecycle, attendance, payroll records, claims, benefits, compensation structures.

### 3.3 Employment Lifecycle

- What it does: Manages status change, transfer, promotion, position or department change, and separation.
- Why it is important: It preserves employment history instead of deleting employees.
- Data it handles: Status transitions, effective dates, remarks, and rows in employment history.
- Connects to: Employee Management. There is no delete function. History is append-only.

### 3.4 Attendance

- What it does: Records daily attendance and manages submit, approve, and reject workflow.
- Why it is important: Attendance affects payroll accuracy and workforce monitoring.
- Data it handles: Date, status, time in and time out, regular hours, overtime, night differential, late and undertime minutes, approval status.
- Connects to: Employees and payroll. Corrections arrive through a new Workforce sync. There is no delete.

### 3.5 Leave

- What it does: Allows employees to file leave and allows authorized staff to review leave synced from Workforce Management.
- Why it is important: Leave explains absences and connects to attendance.
- Data it handles: Leave type, dates, reason, status, approval metadata.
- Connects to: Employee self-service and attendance. Submission and approval now belong to Workforce. Approved leave flows back through `POST /api/v1/workforce/leave/sync`. Old HR leave approval URLs return 404 by design.

### 3.6 Payroll

- What it does: Creates payroll periods and payroll runs, calculates pay, and controls approval, finalization, payment, and voiding.
- Why it is important: This is the core of the system. All salary payments depend on it.
- Data it handles: Periods, runs, per-employee snapshot records, earnings details, deductions details, approvals.
- Connects to: Employees, attendance, salary structures, reports, payslips, analytics, anomaly detection.

### 3.7 Payslip

- What it does: Displays official payslips for released runs only, with PDF, print, and public QR verification.
- Why it is important: It is the legal proof of pay given to employees and verifiable by third parties.
- Data it handles: Stored gross pay, deductions, net pay, earnings and deductions breakdown, QR token.
- Connects to: Payroll runs and records. Unreleased runs return 404. The QR verify page is public and contains no personal or financial data in the token.

### 3.8 Benefits and HMO

- What it does: Manages benefit plans, HMO plans, employee enrollments, dependents, contributions, and reports.
- Why it is important: It tracks non-salary compensation and health coverage.
- Data it handles: Plans, eligibility rules, enrollments, enrollment status, contributions, dependents, utilization.
- Connects to: Employees and reports. Enrollment lifecycle is enroll to activate to suspend or resume to terminate. Plans and enrollments are never deleted. Dependents removal is a status flag only.

The five user-facing areas are HMO Enrollment, Benefits Registration, Benefits Eligibility, Benefits Monitoring, and Benefits Reports. They use the same underlying data.

### 3.9 Claims and Reimbursement

- What it does: Handles claim submission, document verification, approval, reimbursement processing, and history.
- Why it is important: It controls employee expense claims with proper checks and audit.
- Data it handles: Claim type, amounts, documents, verification rows, approval rows, reimbursement rows and events.
- Connects to: Employees and documents. It does not write payroll records. Claims and payroll are separate modules by design.

### 3.10 Compensation Planning

- What it does: Provides advisory planning based on salary bands, employee positioning, budgets, and hypothetical scenarios.
- Why it is important: It is one of the two special thesis features. It helps management review fairness and plan increases without risk.
- Data it handles: Salary structures, salary bands, positioning results, budget pictures, scenario snapshots.
- Connects to: Employees and salary structures for reading only. It never assigns or pays compensation.

### 3.11 Reports

- What it does: Shows read-only aggregations and allows export of the same filtered results to CSV, Excel, and PDF, plus print.
- Why it is important: It provides evidence for payroll, benefits, claims, and analytics.
- Data it handles: Filtered summaries, employee rows, earnings rows, deductions rows, history rows.
- Connects to: Payroll, benefits, claims, analytics. Every export preserves the selected filters so the file matches the screen.

### 3.12 Analytics

- What it does: Shows HR analytics for payroll summary, compensation analysis, claims analytics, benefits utilization, and dashboard reports.
- Why it is important: It converts stored records into trends and key indicators for management.
- Data it handles: Period-based key indicators, status distributions, trends, department breakdowns.
- Connects to: Payroll, compensation, claims, benefits, anomaly detection, and the AI assistant context builder.

### 3.13 Isolation Forest Anomaly Detection

- What it does: Scans a payroll run and flags statistically unusual payroll records for human review.
- Why it is important: It helps reviewers notice possible errors or outliers before or after payment.
- Data it handles: Counts and summaries of scanned, normal, and anomaly records stored in the anomaly ledger.
- Connects to: Payroll runs and analytics. It never approves, finalizes, or changes payroll.

### 3.14 Gemini AI Assistant

- What it does: Answers questions using authorized system summaries through a chatbot at `/ai-assistant` and short analyses on report pages.
- Why it is important: It is the second special thesis feature. It explains data without exposing raw private records.
- Data it handles: Sanitized counts, sums, averages, and distributions only. No names, emails, identifiers, credentials, or row-level personal data.
- Connects to: All modules through permission-gated aggregates. It is read-only and advisory only.

### 3.15 ESS Portal and APIs

- What it does: Gives employees their own portal at `/my` and token APIs for self-service.
- Why it is important: It reduces HR workload and protects privacy through ownership scope.
- Data it handles: Only rows belonging to the logged-in employee through `users.employee_id`.
- Connects to: Payroll, attendance, leave, claims, benefits, profile, dashboard, and notifications.

Main ESS pages: My Dashboard, My Profile, My Leave, My Attendance, My Payroll and My Payslips, My Claims, My Benefits, and My Notifications.

---

## 4. COMPLETE SYSTEM FLOW

### 4.1 Overall system flow

```
Login and role check
  -> Dashboard
    -> Employee Management
      -> Attendance and Leave from Workforce
        -> Payroll Period and Payroll Run
          -> Payslip and Reports
    -> Claims in parallel
    -> Benefits and HMO in parallel
    -> Compensation Planning reads salary data, advisory only
    -> Analytics and Isolation Forest read stored data, advisory only
    -> Gemini AI explains authorized summaries, advisory only
    -> ESS shows own records only
```

### 4.2 Employee flow

```
Create employee
  -> Active employment
    -> Status change, transfer, promotion, or position change
      -> History saved in employment history
    -> Separation when resigned, terminated, or retired
      -> Record kept, never deleted
```

### 4.3 Attendance-to-payroll flow

```
Workforce attendance sync or local attendance record
  -> Employee submits record
    -> Manager approves or rejects
      -> Approved attendance available for payroll review
        -> Payroll run calculation uses stored employee and pay data
```

Attendance does not automatically compute salary. It provides verified factual input for review.

### 4.4 Payroll lifecycle

```
Draft
  -> Calculated
    -> Approved
      -> Finalized
        -> Paid, also called Released
```

Void is a separate audited branch from an eligible state. There is no delete.

Step explanation:
- Draft: Run container is created for a period. Records can be added.
- Calculated: System computes gross, deductions, and net and freezes snapshots.
- Approved: Authorized approver reviews and approves.
- Finalized: Payroll is locked as official.
- Paid: Payroll is marked paid. Finalized plus Paid means Released. Only released runs produce official payslips and reports by default.

### 4.5 Benefits flow

```
Create benefit or HMO plan
  -> Enroll employee
    -> Activate enrollment
      -> Record contributions
        -> Suspend and resume if needed
          -> Terminate when ended
            -> History and reports retained
```

### 4.6 Claims flow

```
Submit claim with documents
  -> Start verification: Submitted to Under Review
    -> Complete verification to Verified, or Fail to Rejected
      -> Approve to Approved, or Reject to Rejected
        -> Process reimbursement to Processed
          -> Mark paid to Paid
            -> Failure is recorded and retryable while Approved
```

Cancel is owner-initiated and history-preserving. There is no delete.

### 4.7 Compensation Planning flow

```
Define salary bands with minimum, midpoint, maximum
  -> Maintain active salary structures per employee
    -> Compute positioning per employee
      -> Review budgets and utilization
        -> Create hypothetical scenario and snapshot totals
          -> Review, export, and decide manually
            -> No automatic application to payroll
```

### 4.8 Gemini AI flow

```
User Request
  -> Refusal and Safety Check
    -> Request Classification
      -> Permission and Data Gate
        -> Data Sanitization
          -> Fast Path or Gemini processing
            -> Response
              -> AI Ledger
```

### 4.9 ESS flow

```
Employee login
  -> My Dashboard
    -> My Profile, My Attendance, My Leave
    -> My Payroll and My Payslips, released runs only
    -> My Claims and My Benefits, own records only
    -> My Notifications
```

Access is based on ownership through `users.employee_id`, not administrative permission.

---

## 5. PAYROLL DEEP DIVE

### Payroll period

A payroll period defines the covered dates, for example September 1 to 15. It is the parent container for one or more payroll runs.

### Payroll run

A payroll run is one calculation event inside a period. It has a run number, status, totals, and linked per-employee records. It moves through the lifecycle by authorized transitions only.

### Earnings

Earnings are pay components added to gross, such as basic pay, overtime, night differential, allowances, bonuses linked for reporting, and incentives where applicable. They are stored as detail rows per payroll record.

### Deductions

Deductions are amounts subtracted from gross, such as tax, social contributions, loan payments, and other lawful deductions. They are stored as detail rows per payroll record.

### Contributions

Contributions are employer and employee shares for benefits or statutory programs. In payroll they appear as deductions or employer costs according to the implemented rules. In benefits they are tracked per enrollment.

### Payroll calculation

Calculation is performed by the authoritative payroll service. There are two explicit paths: standard calculation and explicit rule-driven calculation. The result freezes per-employee gross pay, total deductions, and net pay as a snapshot. Detail earnings and deductions are preserved for audit.

### Approval

Approval is a separate permission from computation. An authorized user reviews the calculated run and moves it from Calculated to Approved. Approvals are recorded with actor and timestamp.

### Finalization

Finalization locks the approved run as official. It requires finalization permission. After finalization, records are not editable through normal means.

### Payment

Payment marks a finalized run as paid. Finalized plus Paid is called Released. Only released runs are used for official payslips and default reports.

### Payslip generation

Payslips are presentation views over stored released records. The controller re-checks eligibility, so unreleased records return 404. Payslips support screen view, PDF, print, and public QR verification.

QR verification is public by design. The token contains only run identifier, employee identifier, and an HMAC-SHA256 signature. It contains no personal or financial data. The system verifies the signature and confirms that the run is Finalized or Paid.

### Payroll reports

Reports include Summary, Employees, Earnings, Deductions, and History. Each page shows the filtered result and can export the exact same result to CSV, Excel, or PDF, or print it. Default scope is released runs. An explicit status filter can inspect other stored states.

### How payroll accuracy is protected

- One authoritative calculation service, not scattered formulas.
- Three-layer authorization: route permission middleware, form request, controller Gate, plus service state machine.
- Separation of duties: compute, approve, finalize, and void use different permissions.
- Snapshot architecture: paid figures never change retroactively.
- No delete route for periods, runs, or records. Correction is through void plus a new corrective run.
- Duplicate payroll record and invalid status transitions are rejected by database and application rules.
- Every important action is written to audit logs.
- Anomaly detection is advisory and cannot change lifecycle state.

---

## 6. COMPENSATION PLANNING DEEP DIVE

### Salary bands

A salary band is a planning reference for a position and department. It defines the acceptable pay range. Bands are managed with deactivate and reactivate. They are never deleted.

### Minimum, midpoint, and maximum

- Minimum: lowest planned salary for the band.
- Midpoint: middle reference, often treated as market or target pay.
- Maximum: highest planned salary for the band.

Example: Junior Staff band has minimum 25,000, midpoint 30,000, maximum 35,000.

### Compa-ratio

Compa-ratio measures current salary against the band midpoint.

Formula:

```
Compa-ratio = Current Salary / Midpoint
```

Example:

```
Current = 28,000
Midpoint = 30,000
Compa-ratio = 28,000 / 30,000 = 0.9333
```

Meaning: 0.93 is about 7 percent below midpoint. 1.00 means at midpoint. Above 1.00 means above midpoint.

### Range position

Range position measures where current salary sits between minimum and maximum.

Formula:

```
Range Position = (Current Salary - Minimum) / (Maximum - Minimum)
```

Example:

```
Current = 28,000
Minimum = 25,000
Maximum = 35,000
Range Position = (28,000 - 25,000) / (35,000 - 25,000)
               = 3,000 / 10,000
               = 0.30
```

Meaning: 0 means at minimum, 0.50 means halfway, 1.00 means at maximum.

### Positioning result

Each employee is labeled:

- Below Range: current salary is below minimum.
- Within Range: current salary is between minimum and maximum.
- Above Range: current salary is above maximum.
- Unbanded: no current salary or no matching band. The system reports insufficient data honestly and never invents a value.

The system also provides a plain insight statement and a needs-review flag for Below Range and Above Range cases. These are labeled Compensation Range Review, not fraud.

### Compensation analysis

Compensation analysis aggregates bonuses, incentives, adjustments, affected headcount, active budgets, and scenario status counts for a selected period. It is used by analytics and the AI assistant.

### Compensation budgets

A budget is an advisory spending envelope. The system computes a budget picture containing budget amount, current cost, planned cost, utilization, and overrun status.

Simple utilization idea:

```
Utilization = Current or Planned Cost / Budget Amount
```

If utilization is above 1.00 or 100 percent, the budget is over the planned envelope. Budgets are archived and reactivated, never deleted.

### Planning scenarios

A planning scenario is a hypothetical what-if calculation. Example inputs: plus 5 percent to a department, plus fixed 2,000 to selected employees, or by department, position, or employee list.

On creation, the system snapshots each in-scope employee's current salary and computed proposed salary plus difference into immutable scenario items. It then computes current total, proposed total, and total difference.

Example:

```
Current total = 500,000
Proposed total after 5 percent = 525,000
Total difference = 25,000
```

Scenario status moves from Draft to Reviewed to Cancelled. Status change is metadata only.

Every scenario screen, comparison, and export is labeled Planning Scenario, Not Applied.

### Why scenarios are NOT automatically applied

- Safety: a mass change should never happen by accident.
- Control: actual pay changes require the separate salary adjustment workflow with approval and audit.
- Thesis scope: planning is advisory by design.
- Audit clarity: snapshots remain comparable because they are immutable.
- There is deliberately no apply method and no apply route.

### Difference between compensation planning and actual payroll processing

Compensation planning answers: What if we change pay? It reads data and simulates totals. It changes nothing.

Actual payroll processing answers: What is the official pay for this period? It calculates, approves, finalizes, pays, and freezes snapshots. It changes official records through authorized transitions.

---

## 7. GEMINI AI DEEP DIVE

### Gemini AI pipeline

The full pipeline is:

```
User Request
→ Refusal and Safety Check
→ Request Classification
→ Permission and Data Gate
→ Data Sanitization
→ Fast Path or Gemini
→ Response
→ AI Ledger
```

### Step 1: User Request

The user sends a question up to 1000 characters plus an optional page context up to 30 characters. Example: "Summarize payroll this period." Conversation history stays in the browser only. It is never saved, logged, or forwarded. Every turn rebuilds fresh server-side context.

### Step 2: Refusal and Safety Check

Before any data access or Gemini call, the system checks:

- Action request: asks to approve, delete, compute, pay, enroll, terminate, or perform an action. Result: read-only refusal. No Gemini call.
- Private data request: asks for passwords, API keys, tokens, government identifiers, contact details, or another person's private information. Result: privacy refusal. No Gemini call.

Refusals are still fingerprinted to the AI ledger with hashes only, never prompt text.

### Step 3: Request Classification

The system classifies intent into sections such as payroll, compensation, structures, benefits, HMO, claims, employees, attendance, analytics, anomalies, predictions, reports, overview, general, and self. Page context can boost the relevant section.

### Step 4: Permission and Data Gate

Each section requires the same view permission as its page. Examples: payroll needs `payroll.view`, compensation needs `compensation.view`, benefits needs `benefits.view`, claims needs `claims.view`, analytics needs `analytics.view`.

If the user lacks permission for a requested module, that section is denied. If no section is authorized, the system returns an honest unavailable message. Linked employees receive only the self section for general and explicit my questions, limited to their own `employee_id`, with payroll further limited to released runs.

Only the sections needed for the intent are built. The whole database is never loaded. Only aggregates are produced.

### Step 5: Data Sanitization

The sanitizer is the choke point. Both the fast path and Gemini only see sanitized aggregates.

It removes or blocks sensitive key tokens such as identifiers, names, emails, phones, addresses, tokens, passwords, government IDs, and free-text fields. It limits keys, depth, and string length. The bare employees section is emitted under the safe workforce key. The API key is never included in context and never returned to the frontend.

### Step 6: Fast Path or Gemini

- Fast Path: simple factual questions are answered deterministically from sanitized aggregates. Example: headcount or totals already present. No Gemini call, no latency, no availability risk.
- Gemini: analytical or explanatory questions are sent with a fixed prompt plus grounding instruction and chatbot system instruction. Gemini must use only supplied data and state insufficiency honestly instead of estimating.

Per-page analyses on payroll, claims, benefits, and analytics use fixed prompts with POST-only throttled endpoints and no free-text input. The interactive chatbot is the primary interface.

### Step 7: Response

If generation succeeds, the user receives explanatory text plus intent and authorized sections. If it fails or returns no text, the user receives: "AI assistance is currently unavailable. Existing reports and analytics remain available." Raw API errors are never shown. Pages keep working.

Configuration uses environment variables only: API key, model default gemini-3.5-flash, timeouts, output token limits, and thinking level. Empty key means gracefully unavailable.

Resilience: at most two outbound attempts per call. Exactly one retry for transient 429, 500-level, timeout, or empty-200 responses. The service never throws for transport or model failures.

### Step 8: AI Ledger

Every attempt is logged to `ai_assistant_logs` with a short excerpt up to 2000 characters and to audit logs. Logs contain no API key, prompt secrets, or raw business data. One debug log line records outcome, timings, section counts, and sanitized context size only.

### What Gemini is used for

Gemini is used to explain authorized summaries, trends, and report insights in plain language. It does not calculate payroll, approve items, or retrieve individual private records.

### What information can be sent

Only minimized aggregates: counts, sums, averages, status and type distributions, budget pictures without identifiers, scenario totals, and released payroll totals.

### What information should not be sent

Names, employee numbers, emails, phones, addresses, government IDs, credentials, tokens, API keys, remarks, document contents, row-level personal data, and full database rows must not be sent. The sanitizer enforces this.

### How employee data is protected

Permission checks come first, data minimization second, sanitization third, grounding rules fourth, and audit logging fifth. Ownership scope ensures one employee never receives another employee's rows.

### Why aggregate and sanitized information is used

It reduces privacy risk, reduces prompt size and cost, prevents identification, and keeps answers focused on management insight rather than personal data.

### How unavailable responses are handled

The system shows a friendly unavailable message. Existing reports and analytics remain available. No retry loop is exposed to the user.

### How AI activity is recorded

Through the AI ledger and audit logs with excerpt limits and redacted secrets.

### Why Gemini does not directly modify payroll

Gemini has no access to business models, no calculation methods, and no mutation routes. Callers supply pre-built context only. All payroll changes require authenticated form submissions with permissions and state-machine transitions. This separation is intentional for safety and audit.

---

## 8. ISOLATION FOREST

### What Isolation Forest is

Isolation Forest is an unsupervised anomaly detection method. It isolates unusual points by randomly partitioning data. Points that are isolated quickly are more likely to be unusual. The system uses a deterministic PHP-native implementation. The detector name is `isolation_forest`.

### Why it is used

Payroll has no large labeled fraud dataset. A supervised model would need confirmed fraud examples. Isolation Forest can find outliers from normal payroll history without labeled training data. It is also lightweight because it needs no separate Python service.

### What a payroll anomaly means

A payroll anomaly means an unusual payroll pattern was detected and needs human review. It does not mean fraud, error, or guilt. Example wording: "Unusual payroll pattern detected, for review."

### How payroll data is analyzed

The system builds a baseline from released historical runs, excluding the candidate run from its own baseline. It scores the candidate run records against that baseline. Results are saved idempotently to `payroll_anomaly_detections`. Re-scanning the same run does not duplicate rows. If the run has no records or baseline history is insufficient, the system returns an honest insufficient or invalid state and writes no rows.

### What Anomaly and Normal mean

- Normal: record is consistent with baseline distribution.
- Anomaly: record is statistically distant from baseline and flagged for review.

The assistant and analytics show counts only, not per-person scores or identities.

### Why it is advisory and does not automatically change payroll

Payroll decisions require human approval and legal responsibility. Automatic blocking could delay legitimate pay due to statistical noise. Therefore results never approve, reject, finalize, void, or pay. Review transitions are separate: detected to reviewed to resolved, with dismissed as a terminal branch. Payroll tables are never written by the detector. Only the detection ledger and audit logs are written.

### Limitations when there is insufficient historical data

The detector needs a minimum number of baseline runs and records. With too little history, it reports insufficiency honestly instead of fabricating results. New deployments should accumulate released runs before relying on anomaly summaries.

---

## 9. SECURITY AND DATA INTEGRITY

### Authentication

Users log in with Laravel session authentication. Login has IP throttling, account lockout after repeated failures, generic error messages, timing equalization, session regeneration on login and password change, and session invalidation on logout. There is no JSON API fallback for web login.

Forced password change confines accounts with `must_change_password` until they update. Admin password reset uses the same forced-change workflow. Email password-reset links are deferred by design.

Email two-factor challenge is available for added verification with attempt caps, resend cooldown, and throttles.

### Roles and permissions

The system uses three roles: Admin, Manager, and Employee. Permissions are grouped by module, for example `payroll.view`, `payroll.compute`, `payroll.approve`, `payroll.finalize`, `payroll.void`, `compensation.view`, `compensation.manage`, `claims.view`, `claims.review`, `claims.approve`, `claims.process`, `benefits.view`, `benefits.manage`, `attendance.view`, `employees.view`, and `analytics.view`.

Staff routes use `permission` middleware plus controller Gate re-checks. This defense in depth means a middleware gap alone cannot expose data.

Employee self-service uses ownership, not administrative permission. Controllers and policies check `users.employee_id` and released-only rules.

### Protected data

Protected data includes passwords, API keys, tokens, session data, government identifiers, contact information, salary details beyond authorized aggregates, claim documents, and dependent information. The system minimizes exposure through permission gates, ownership scope, private document storage with authorized download only, and AI sanitization.

Sensitive government numbers require `employees.view_sensitive` where implemented.

### Database integrity

Integrity is enforced through migrations, foreign keys with RESTRICT, CASCADE, or SET NULL rules, unique constraints that reject duplicate payroll records and duplicate attendance, CHECK constraints for enums and date order, non-negative amount checks, and append-only design for history, adjustments, budgets, scenarios, verifications, approvals, reimbursements, contributions, and audit logs.

### Payroll approval and finalization

Computation, approval, finalization, and voiding use separate permissions and a service state machine. Invalid transitions are rejected. No delete route exists.

### AI data sanitization

All AI context passes through `sanitizeContext` with key limits, depth limits, string limits, and sensitive-token filtering. The API key travels only in the outbound HTTPS header. It is never logged, persisted, or exposed to Blade, JavaScript, or exports.

### Audit and ledger records

Audit logs record login, lockout, logout, password, user, role, payroll transitions, compensation exports and scenario creation, claim transitions, benefits actions, AI generations, and anomaly scans. Secrets are redacted. Audit rows have no write or edit interface. AI generations have a separate AI ledger with short excerpts.

Workforce syncs and report exports are also logged for traceability.

### Why sensitive employee information should be protected

Payroll and HR data can cause identity theft, discrimination, or legal liability if leaked. Protection follows data minimization and least privilege, consistent with privacy obligations. Aggregates are shared for management insight. Raw personal data stays behind authorization.

---

## 10. POSSIBLE PANEL QUESTIONS WITH MODEL ANSWERS

### A. Basic questions

**QUESTION:** What is your thesis title and system name?
**MODEL ANSWER:** Our system is the Payroll Management and Benefits System. It manages payroll, compensation planning, claims, benefits, attendance, analytics, and employee self-service with Gemini AI assistance.
**KEY POINTS TO REMEMBER:** Say full system name. Mention special features. Keep under 20 seconds.

**QUESTION:** What problem does your system solve?
**MODEL ANSWER:** It replaces manual spreadsheet payroll which is error-prone and has no approval control, audit trail, history preservation, or planning insight. Our system provides one authoritative calculation service, controlled approvals, immutable history, verifiable payslips, and advisory planning and AI explanation.
**KEY POINTS TO REMEMBER:** Manual process. Errors. No audit. No control. Our solution.

**QUESTION:** Who will use the system?
**MODEL ANSWER:** Admin for full management, Manager for approvals, planning, and analytics, and Employee for self-service of own records. An external verifier can also use public QR verification without an account.
**KEY POINTS TO REMEMBER:** 3 roles. Ownership for employees. Public QR is guest-accessible by design.

**QUESTION:** What is the scope of the study?
**MODEL ANSWER:** In scope are employee management, attendance, payroll lifecycle, payslips with QR verification, claims, benefits and HMO, compensation planning, analytics with anomaly detection, ESS, RBAC with audit, and Gemini explanations with exports. Out of scope are bank disbursement, BIR filing, biometric hardware, and email password-reset links.
**KEY POINTS TO REMEMBER:** List in-scope briefly. State out-of-scope honestly.

**QUESTION:** What methodology did you use?
**MODEL ANSWER:** We used a controlled rebuild in steps: database design, authentication and RBAC, business modules, compensation planning, AI and anomaly detection, then hardening. Each step had tests and local commits. Legacy data was never modified and production was untouched until deployment.
**KEY POINTS TO REMEMBER:** Step-by-step. Tests per step. Legacy preserved.

### B. System questions

**QUESTION:** What is the overall system flow?
**MODEL ANSWER:** Employees to attendance and Workforce leave sync to payroll period and run through Draft to Paid to payslip and reports. Claims, benefits, planning, analytics, and AI run as supporting or advisory tracks. ESS shows own records only.
**KEY POINTS TO REMEMBER:** Core chain first. Parallel tracks second. Advisory layers last.

**QUESTION:** How are modules connected?
**MODEL ANSWER:** Employee master is the foundation. Attendance and salary structures feed payroll review. Payroll runs produce snapshots for payslips, reports, and analytics. Claims and benefits use the same employee base but never write payroll. Planning and AI only read aggregates.
**KEY POINTS TO REMEMBER:** Employee is center. Payroll is core output. Others support or report.

**QUESTION:** Why did you choose Laravel and Blade instead of a separate frontend framework?
**MODEL ANSWER:** Laravel provides built-in authentication, authorization, validation, and audit support with server-side security. Blade keeps the system simple, secure, and fast to develop without a separate API and frontend to maintain.
**KEY POINTS TO REMEMBER:** Simplicity. Built-in security. Single codebase.

**QUESTION:** Why PostgreSQL and Supabase?
**MODEL ANSWER:** PostgreSQL supports strong constraints, foreign keys, and reliable transactions needed for payroll. Supabase provides managed PostgreSQL with TLS. Local SQLite is used only for development and tests.
**KEY POINTS TO REMEMBER:** Integrity. Managed hosting. TLS required.

**QUESTION:** How do employees access the system?
**MODEL ANSWER:** Employees log in and use the My portal at slash-my for dashboard, profile, leave, attendance, payroll, payslips, claims, benefits, and notifications. Token APIs support the same ownership scope for authorized clients.
**KEY POINTS TO REMEMBER:** Slash-my prefix. Ownership scope. Released payroll only.

### C. Payroll questions

**QUESTION:** Walk us through payroll computation.
**MODEL ANSWER:** Create a period, create a run in Draft, add per-employee records, run Calculate or Calculate-with-Rules to freeze gross, deductions, and net snapshots, then Approve, Finalize, and Pay. Only Released runs produce official payslips and default reports.
**KEY POINTS TO REMEMBER:** Period. Run. Calculate. Approve. Finalize. Pay.

**QUESTION:** What is the difference between standard Calculate and Calculate-with-Rules?
**MODEL ANSWER:** Standard Calculate uses the authoritative payroll aggregation service. Calculate-with-Rules explicitly applies the verified 07 rule set through the rule-driven service. Both require compute permission and Draft state and are audited.
**KEY POINTS TO REMEMBER:** Same authorization. Different explicit rule path.

**QUESTION:** Why do you use snapshots instead of computing on the fly?
**MODEL ANSWER:** Payslips must remain unchanged after payment even if salary rules later change. Snapshots freeze official figures for legal and audit reproducibility.
**KEY POINTS TO REMEMBER:** Immutability. Reproducibility. Audit.

**QUESTION:** How do you correct a paid payroll with an error?
**MODEL ANSWER:** We do not edit or delete it. We void the run if eligible with void permission and audit, then create a corrective run. History is preserved.
**KEY POINTS TO REMEMBER:** No edit. No delete. Void plus new run.

**QUESTION:** How does QR verification work and is it safe to be public?
**MODEL ANSWER:** The QR token contains only run identifier, employee identifier, and an HMAC-SHA256 signature with the server secret. It contains no personal or financial data. The verifier checks the signature and confirms the run is Finalized or Paid. Tampered tokens fail.
**KEY POINTS TO REMEMBER:** HMAC signature. No PII in token. Released check.

**QUESTION:** What reports are available?
**MODEL ANSWER:** Payroll Summary, Employees, Earnings, Deductions, and History, each with CSV, Excel, PDF, and print of the same filtered results.
**KEY POINTS TO REMEMBER:** Same data on screen and export. Released by default.

### D. Compensation Planning questions

**QUESTION:** What is Integrated Compensation Planning?
**MODEL ANSWER:** It is an advisory feature inside Compensation that reviews salary-band positioning, budget utilization, and hypothetical scenarios. It never assigns or pays compensation.
**KEY POINTS TO REMEMBER:** Advisory only. Inside Compensation module. No auto-apply.

**QUESTION:** What is a salary band?
**MODEL ANSWER:** A planning reference that defines minimum, midpoint, and maximum pay for a position and department. Bands are deactivated or reactivated, never deleted.
**KEY POINTS TO REMEMBER:** Min, mid, max. Per position and department.

**QUESTION:** What is compa-ratio? Give the formula and example.
**MODEL ANSWER:** Compa-ratio equals current salary divided by midpoint. For example, 28,000 divided by 30,000 equals 0.9333, which means about 7 percent below midpoint.
**KEY POINTS TO REMEMBER:** Current over midpoint. 1.00 means at midpoint.

**QUESTION:** What is range position? Give the formula and example.
**MODEL ANSWER:** Range position equals current minus minimum divided by maximum minus minimum. For example, 28,000 minus 25,000 divided by 35,000 minus 25,000 equals 0.30, meaning 30 percent up from minimum.
**KEY POINTS TO REMEMBER:** 0 at min. 1.00 at max. Null if missing data.

**QUESTION:** What do Below Range, Within Range, Above Range, and Unbanded mean?
**MODEL ANSWER:** Below Range means current is below minimum. Within Range means between minimum and maximum. Above Range means above maximum. Unbanded means no salary or no band, reported honestly as insufficient data.
**KEY POINTS TO REMEMBER:** Three banded labels plus honest Unbanded.

**QUESTION:** What is a compensation budget picture?
**MODEL ANSWER:** It compares an advisory budget envelope against current cost and planned cost to show utilization and overrun status for review.
**KEY POINTS TO REMEMBER:** Envelope. Utilization. Overrun flag.

**QUESTION:** What is a planning scenario?
**MODEL ANSWER:** It is a hypothetical what-if such as plus 5 percent to a department. On creation it snapshots current, proposed, and difference per employee immutably and computes current total, proposed total, and total difference. Status is Draft to Reviewed to Cancelled.
**KEY POINTS TO REMEMBER:** Snapshot immutable. Totals compared. Metadata status only.

**QUESTION:** Why are scenarios not automatically applied to payroll?
**MODEL ANSWER:** To prevent accidental mass changes, to require separate human approval through the salary adjustment workflow, to keep planning auditable, and because the thesis design defines planning as advisory. There is no apply route or method by design, and every surface says Planning Scenario, Not Applied.
**KEY POINTS TO REMEMBER:** Safety. Control. Audit. No apply path exists.

**QUESTION:** What is the difference between planning and actual payroll processing?
**MODEL ANSWER:** Planning simulates what-if totals and changes nothing. Payroll processing calculates, approves, finalizes, pays, and freezes official snapshots and changes official records.
**KEY POINTS TO REMEMBER:** Planning reads. Payroll writes through authorization.

### E. Gemini AI questions

**QUESTION:** What is Gemini used for in your system?
**MODEL ANSWER:** Gemini explains authorized system summaries in plain language through the chatbot and short fixed analyses on report pages. It is advisory only.
**KEY POINTS TO REMEMBER:** Explanation. Not calculation. Not action.

**QUESTION:** Explain your Gemini pipeline step by step.
**MODEL ANSWER:** User request to refusal and safety check to request classification to permission and data gate to data sanitization to fast path or Gemini to response to AI ledger.
**KEY POINTS TO REMEMBER:** Memorize 8 steps in order.

**QUESTION:** What data is sent to Gemini?
**MODEL ANSWER:** Only sanitized aggregates such as counts, sums, averages, and distributions for authorized sections, plus the current question and grounding instruction.
**KEY POINTS TO REMEMBER:** Aggregates only. No raw rows.

**QUESTION:** What data is never sent to Gemini?
**MODEL ANSWER:** Names, employee numbers, emails, phones, addresses, government IDs, passwords, keys, tokens, remarks, document contents, and row-level personal data are never sent.
**KEY POINTS TO REMEMBER:** List PII categories. Sanitizer enforces.

**QUESTION:** How do you prevent hallucination or invented numbers?
**MODEL ANSWER:** Through grounding instructions that require use of supplied data only, honest insufficiency statements, bounded sanitized context, deterministic fast path for simple facts, and ledger review.
**KEY POINTS TO REMEMBER:** Grounding. Insufficiency over estimation.

**QUESTION:** What happens if Gemini is unavailable or the key is missing?
**MODEL ANSWER:** The system shows AI assistance is currently unavailable while existing reports and analytics remain available. Pages keep working. At most one retry is attempted and the service never throws.
**KEY POINTS TO REMEMBER:** Graceful degradation. No page break.

**QUESTION:** How is AI activity recorded?
**MODEL ANSWER:** Every attempt is logged to the AI ledger with a short excerpt up to 2000 characters and to audit logs with secrets redacted, plus one debug line with timings and counts only.
**KEY POINTS TO REMEMBER:** Ledger plus audit. Excerpt limit. No secrets.

**QUESTION:** Why can Gemini not modify payroll?
**MODEL ANSWER:** Gemini has no access to business models, no calculation methods, and no mutation routes. It returns text only. All payroll changes require authenticated forms with permissions and state-machine transitions.
**KEY POINTS TO REMEMBER:** Text only. Separation by architecture.

### F. Isolation Forest questions

**QUESTION:** What is Isolation Forest?
**MODEL ANSWER:** It is an unsupervised anomaly detection method that isolates unusual points by random partitioning. Quickly isolated points are more likely unusual. Our version is deterministic and PHP-native.
**KEY POINTS TO REMEMBER:** Unsupervised. No labeled fraud data needed.

**QUESTION:** Why did you choose Isolation Forest for payroll?
**MODEL ANSWER:** Because payroll has no large labeled fraud dataset, and Isolation Forest finds outliers from normal history without training labels while remaining lightweight with no Python service.
**KEY POINTS TO REMEMBER:** No labels needed. Lightweight.

**QUESTION:** What does Anomaly versus Normal mean?
**MODEL ANSWER:** Normal means consistent with baseline. Anomaly means statistically distant and flagged for review. It does not mean fraud.
**KEY POINTS TO REMEMBER:** Advisory wording. Human review required.

**QUESTION:** Why does it not automatically block or change payroll?
**MODEL ANSWER:** Because statistical outliers can be legitimate and payroll decisions need human and legal responsibility. Results are stored in a separate ledger and never drive lifecycle transitions.
**KEY POINTS TO REMEMBER:** Separate ledger. Never touches payroll tables.

**QUESTION:** What happens with insufficient history?
**MODEL ANSWER:** The system returns an honest insufficient state and writes no rows instead of fabricating results. More released runs are needed first.
**KEY POINTS TO REMEMBER:** Honest insufficiency. No rows written.

### G. Security questions

**QUESTION:** How do you secure login?
**MODEL ANSWER:** Through session authentication with throttling, lockout, generic errors, forced password change, secure HttpOnly cookies, idle and absolute timeouts, session regeneration and invalidation, and email two-factor challenge where enabled.
**KEY POINTS TO REMEMBER:** Throttle. Lockout. Timeouts. 2FA.

**QUESTION:** How do you enforce roles and permissions?
**MODEL ANSWER:** Staff routes require permission middleware and controllers re-check with Gate authorization. ESS uses ownership through users dot employee_id and policies. The same rules are enforced in the AI context builder.
**KEY POINTS TO REMEMBER:** Middleware plus Gate. Ownership for employees.

**QUESTION:** How do you protect sensitive employee data?
**MODEL ANSWER:** Through least privilege, ownership scope, private document storage with authorized download, view-sensitive permission for government numbers, AI sanitization, and append-only audit with redacted secrets.
**KEY POINTS TO REMEMBER:** Minimize. Gate. Sanitize. Audit.

**QUESTION:** What prevents a user from editing the URL to see another employee's payslip?
**MODEL ANSWER:** Server-side ownership and policy checks plus released-only eligibility. Unauthorized access returns 403 or 404 and is audited. The frontend never decides access.
**KEY POINTS TO REMEMBER:** Server-side check. No frontend trust.

### H. Technical questions

**QUESTION:** How did you test the system?
**MODEL ANSWER:** Through PHPUnit feature and unit tests against in-memory SQLite, plus migration status checks, rollback verification, and browser verification on local server. The baseline had 1213 tests passing.
**KEY POINTS TO REMEMBER:** Automated tests. Migration checks. Browser check.

**QUESTION:** How is the database deployed?
**MODEL ANSWER:** Through Laravel migrations in dependency order, environment-based PostgreSQL configuration with TLS, first admin created by payroll colon create-admin command, and no default credentials in code.
**KEY POINTS TO REMEMBER:** Migrations. Env config. No hardcoded secrets.

**QUESTION:** How do exports keep consistency?
**MODEL ANSWER:** Each export reuses the same filtered query as the page and preserves filters through the query string, so CSV, Excel, PDF, and print reproduce the same scope.
**KEY POINTS TO REMEMBER:** Same query. Same filters.

### I. Difficult and trap questions

**QUESTION:** Can your system automatically increase salaries from a scenario?
**MODEL ANSWER:** No. There is no apply function, route, or method. Actual increases use the separate salary adjustment workflow with approval and audit.
**KEY POINTS TO REMEMBER:** Say no clearly. Point to adjustment workflow.

**QUESTION:** Does your AI decide who committed fraud?
**MODEL ANSWER:** No. Both Isolation Forest and Gemini are advisory. They flag or explain patterns for review and never accuse any employee of fraud.
**KEY POINTS TO REMEMBER:** Never say fraud. Say for review.

**QUESTION:** Is employee data sent to Google? Is that safe?
**MODEL ANSWER:** Only minimized sanitized aggregates for authorized modules are sent over HTTPS, with raw personal data removed. This is a trade-off of using a third-party model, and on-premise AI is future work subject to privacy policy review.
**KEY POINTS TO REMEMBER:** Honest trade-off. Aggregates only. Future work.

**QUESTION:** Can your system file taxes or transfer money to banks?
**MODEL ANSWER:** No. That is outside the current scope. Our payment step marks a run as paid for records and audit. Bank integration and BIR filing are planned enhancements and are not currently implemented.
**KEY POINTS TO REMEMBER:** Use safe scope sentence. Do not invent integration.

**QUESTION:** What are your limitations and future work?
**MODEL ANSWER:** Limitations include no bank disbursement, no BIR filing, no biometric device, AI needs internet and key, anomaly needs history minimum, and role matrix is seeded. Future work includes gated scenario apply with approval, disbursement integration, on-premise AI option, and session revocation interface.
**KEY POINTS TO REMEMBER:** Honest limits. Concrete next steps.

---

## 11. IMPORTANT DEFINITIONS

- Payroll Run: One calculation event inside a payroll period with a controlled status lifecycle.
- Gross Pay: Total earnings before deductions.
- Net Pay: Gross pay minus total deductions. Formula: Net equals Gross minus Deductions.
- Deduction: Amount subtracted from gross, such as tax, contributions, or loan payments.
- Contribution: Employer or employee share for benefits or statutory programs.
- Compa-Ratio: Current salary divided by band midpoint. Formula: Current over Midpoint.
- Range Position: Position between minimum and maximum. Formula: Current minus Minimum divided by Maximum minus Minimum.
- Compensation Budget: Advisory spending envelope compared against current and planned cost.
- Planning Scenario: Hypothetical what-if snapshot with current, proposed, and difference totals. Labeled Not Applied.
- Gemini AI: Google generative AI model used here only for advisory explanation of sanitized aggregates.
- Data Sanitization: Filtering process that removes sensitive keys and limits context before AI processing.
- Isolation Forest: Unsupervised anomaly detection method that flags statistically unusual points.
- Payroll Anomaly: Unusual payroll pattern flagged for human review, not a fraud finding.
- Finalized Payroll: Approved payroll locked as official. Paid plus Finalized means Released.
- ESS: Employee Self-Service portal showing only the logged-in employee's own records.

---

## 12. WHAT NOT TO SAY DURING DEFENSE

Do not claim the following unless actually implemented and demonstrated:

- Do not say the system automatically transfers money to banks. It only marks runs as paid for records.
- Do not say the system files BIR, SSS, PhilHealth, or Pag-IBIG reports. Those integrations are not implemented.
- Do not say scenarios automatically update salaries. There is no apply function.
- Do not say Gemini or Isolation Forest decides fraud or approves payroll. Both are advisory only.
- Do not say the system uses fingerprint or biometric hardware. Attendance uses records and Workforce sync.
- Do not say there is a mobile app. Access is web plus token API.
- Do not say email password-reset links exist. Admin reset uses forced-change workflow.
- Do not say roles and permissions have a full CRUD interface. The matrix is seeded and extensible through code.
- Do not say AI works offline or without a key. It requires configuration and internet and fails gracefully.
- Do not invent accuracy percentages, cost savings, or user satisfaction numbers without evidence.

Safe responses for uncertain questions:

- "That feature is outside the current scope of the system."
- "That is a planned enhancement and is not currently implemented."
- "Our current implementation does X. We can validate Y as a next step."
- "The system reports insufficiency honestly instead of estimating in that case."

---

## 13. LIVE DEMO REVIEW

Demonstrate in this order. Say one short line per section.

**Dashboard:**
- Show KPIs, pending approvals, and quick actions.
- Say: "This shows the current status and pending work for my role."

**Employees:**
- Show directory and open one profile with history.
- Say: "This is the master record. Employees are never deleted. Changes are kept as history."

**Attendance:**
- Show records and approve or reject workflow.
- Say: "Attendance is factual and approval-controlled. Corrections come through Workforce sync."

**Payroll:**
- Show periods, open a run, explain Draft to Calculated to Approved to Finalized to Paid.
- Say: "Each run is calculated once, reviewed separately, locked, then paid. Void is used instead of delete."

**Payslip:**
- Open a released payslip, show PDF, scan QR to public verify page.
- Say: "Only released runs have official payslips. QR verification works without login and contains no private data."

**Benefits:**
- Show overview, HMO enrollment, eligibility, and one enrollment lifecycle.
- Say: "Plans and enrollments are preserved. Only status changes, never deletion."

**Claims:**
- Show submission, verification queue, approval queue, reimbursement queue, and history.
- Say: "Each stage has a separate permission and full history."

**Compensation Planning:**
- Show planning hub, positioning with Below, Within, Above, and Unbanded, one budget picture, and one scenario with Not Applied label and totals.
- Say: "This is advisory planning. It analyzes fairness and simulates totals but never changes payroll."

**Gemini AI:**
- Ask one factual question, one analytical question, and one refusal example such as approve my payroll.
- Say: "The assistant explains authorized summaries only. It is read-only, sanitized, and audited."

**Analytics and Isolation Forest:**
- Show trends and one anomaly summary for a run.
- Say: "Anomalies are unusual patterns for review, not fraud findings, and never block payroll."

**Reports:**
- Show one report and one export with the same filter.
- Say: "Exports reproduce exactly what is shown on screen."

**ESS:**
- Log in as employee in another window and show My Payroll, My Claims, and My Benefits.
- Say: "Employees see only their own records through ownership checks."

If something fails, say: "AI assistance is currently unavailable, but reports remain available," or "Baseline history is insufficient, so the detector honestly reports insufficiency," then continue.

---

## 14. ONE-PAGE CHEAT SHEET

- System purpose: Accurate, controlled, and auditable payroll with benefits, claims, planning, analytics, and safe AI explanation.
- Main flow: Employees to Attendance to Period to Run Draft to Calculated to Approved to Finalized to Paid to Payslip QR to Reports.
- 3 roles: Admin has full access. Manager has operations and approvals. Employee has own records only.
- Payroll lifecycle: Draft to Calculated to Approved to Finalized to Paid equals Released. No delete. Void only.
- Compensation Planning: Bands define min, mid, max. Compa-ratio equals current over midpoint. Range position equals current minus min over max minus min. Budgets show utilization. Scenarios snapshot totals and are Not Applied.
- Gemini AI: Request to Safety check to Classification to Permission gate to Sanitization to Fast Path or Gemini to Response to Ledger. Read-only. Aggregates only. Graceful unavailable message.
- Isolation Forest: Unsupervised outlier detection against released baseline. Advisory counts only. Honest insufficiency when history is lacking.
- Security: Session auth, lockout, throttle, 2FA, timeouts, permission plus Gate, ownership for ESS, sanitization, append-only audit.
- Most important formulas: Net equals Gross minus Deductions. Compa-ratio equals Current over Midpoint. Range Position equals Current minus Minimum over Maximum minus Minimum.
- Safety lines: No delete, void only. Released-only payslips. Planning never applies. AI never mutates and never sees PII.

---

## 15. FINAL PRE-DEFENSE CHECKLIST

- [ ] Review the 30-second opening until it can be said without reading.
- [ ] Review the overall system flow and payroll lifecycle in order.
- [ ] Review Compensation Planning formulas with one numeric example each.
- [ ] Review the 8-step Gemini AI pipeline in order.
- [ ] Review Isolation Forest meaning, advisory nature, and insufficient-history behavior.
- [ ] Review payroll protection: snapshots, separation of duties, no delete, released-only payslips.
- [ ] Review security: authentication, 3 roles, ownership, sanitization, audit.
- [ ] Practice explaining every module in two sentences: what it does and why it matters.
- [ ] Verify the live demo path works: Dashboard, Employees, Attendance, Payroll, Payslip, Benefits, Claims, Compensation Planning, Gemini AI, Analytics, Reports, ESS.
- [ ] Verify logins for Admin, Manager, and Employee, plus public QR verification without login.
- [ ] Verify PDF, Excel, and CSV exports open and match screen filters.
- [ ] Prepare honest answers for out-of-scope questions using the safe scope sentences.
S
