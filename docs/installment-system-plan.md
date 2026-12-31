# Individual Student Installment System — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> Created: 2026-12-31
> Status: Ready for review

**Goal:** Implement an opt-in, unified installment system for individual students with full control over first payment date, weekly/monthly/per-semester schedules (count-based or fixed-amount + per-row editing), automatic waterfall reconciliation into typed `payments` rows, unified receipts, mid-year drift detection/rebalancing, Collections Tracker, Guardian Dues schedule display, Arrears/Letters integration, and printable Parent Schedule/Agreement PDF.

**Architecture:** Four normalized installment tables (`installment_plans`, `installments`, `installment_payment_batches`, `installment_allocations`) plus nullable `payments.installment_payment_batch_id`. A pure `InstallmentScheduleGenerator` computes dates/amounts and installment statuses; `InstallmentAllocationService` handles priority auto-splitting into typed `Payment` rows and deterministic FIFO waterfall reconciliation (also triggered via `PaymentObserver` on normal payment CRUD); `InstallmentPlanService` manages plan lifecycle, drift detection/rebalancing, and remaining-schedule regeneration.

**Tech Stack:** Laravel 11 + MySQL + Spatie Permissions + Spatie Activitylog (`LogsActivityInArabic`) + `spatie/laravel-pdf` + `maatwebsite/excel` + Pest 4 (`DatabaseTransactions`), React 19 + Vite + React Router 7 + TanStack Query + MUI + CSS Modules + Vitest.

---

## Global Constraints

1. **Opt-in & Uniqueness**: At most one `active` installment plan per `(student_id, academic_year)`, enforced at DB level via nullable unique `active_scope = "{$student_id}|{$academic_year}"` (set to `NULL` when cancelled). Students without an active plan keep existing lump-sum behavior untouched.
2. **Unified Fee Coverage**: Covers all remaining student fees in the academic year combined (`مصروفات ادارية`, `مصروفات دراسية` net of exemptions, `مصروفات الكتب`, `مصروفات الزي`, `مستحقات اضافية`, and `مصروفات سحب الملف` if withdrawn).
3. **Auto-Allocation Priority & Overpayment Cap**: Collecting against an installment plan auto-splits into underlying typed `payments` rows in strict priority order: `ADMINISTRATIVE → TUITION → BOOK → UNIFORM → ADDITIONAL → WITHDRAWAL` (if withdrawn). Payments exceeding the student's live total remaining balance are rejected (`422`).
4. **No Double-Counting Pre-Plan or Down Payments**: `installment_plans.payments_watermark_id` captures `MAX(payments.id)` for `(student_id, academic_year)` after any upfront down payment is recorded; only payments with `id > payments_watermark_id` (and not marked `is_down_payment`) waterfall into scheduled installments.
5. **No Silent Drift Mutation**: Mid-year fee/exemption/purchase changes never silently rewrite agreed installments; live drift (`actual_remaining - scheduled_unpaid`) is surfaced with explicit one-click rebalance (`spread` or `append`).
6. **Overdue & Grace Days**: Per-plan `grace_days` (default `0`, unsigned small int). An installment with `remaining > 0` is `overdue` strictly when `today > due_date + grace_days`; `due_today` when `due_date == today`; `within_grace` when `due_date < today <= due_date + grace_days`; `upcoming` when `due_date > today`. No automatic late penalties.
7. **Withdrawn / Transferred Students**: Active plans become paused (`is_paused = withdrawn || transferred_out`), badged `منسحب` / `محول`, excluded from default Collections Tracker and Overdue Arrears/Letters unless `include_inactive=true` is passed, while remaining settleable or cancellable.
8. **Permissions**: Reuse existing permissions — `authorization:update payments` for student plan management/collection/agreement PDF/unified batch receipts, and `authorization:view payment-reports` for Collections Tracker, Guardian Dues, and Arrears reports/letters. Mount all installment routes OUTSIDE the implicit `Route::middleware(['authorization'])` group in `routes/api.php` so `Authorization` middleware does not look up non-existent `installment-plans` permissions.
9. **Arabic RTL, Activity Logging & Exports**: All new Eloquent models use `App\Traits\LogsActivityInArabic`. All PDFs use `<x-styles/>`, `<x-pdf-header>`, `->footerView('components.pdf-footer')`, and `generateReportUUID()`. All Excel exports implement `FromView, ShouldAutoSize, WithEvents` with RTL sheet direction matching `ArrearsExport`.
10. **Knowledge Graph**: After code implementation finishes, run `graphify update .` (via `/home/abdelrahman/.local/share/uv/tools/graphifyy/bin/python -m graphify update .` or `graphify update .` if in PATH).

---

## Review Focus

1. **Pre-plan & upfront down payment double-counting**: Pre-existing payments and upfront `مقدم` payments recorded during plan creation must never settle Installment #1 — only post-watermark payments waterfall into scheduled rows. *(Pinned in Task 3 & Task 4)*
2. **Backdated & edited/deleted normal payments**: Recording a normal payment with a past `date` after plan creation, or editing/deleting an existing post-plan `Payment` in `PaymentsTable`, must deterministically re-run waterfall allocations via `PaymentObserver` without stale `paid_amount` or orphaned rows. *(Pinned in Task 3)*
3. **Duplicate active plans & overpayment races**: Creating two concurrent active plans for `(student_id, academic_year)` fails cleanly via `active_scope` unique constraint, and paying more than the student's live remaining balance fails with `422` Arabic validation message inside a locked transaction. *(Pinned in Task 3 & Task 4)*
4. **Month-end anchoring & cent-exact rounding**: Monthly cadence starting `2026-01-31` for 4 installments generates `2026-01-31`, `2026-02-28`, `2026-03-31`, `2026-04-30` (anchor-day clamping, not drifting permanently to the 28th); splitting `1000.00` by 3 produces `333.33`, `333.33`, `333.34` summing to `1000.00`. *(Pinned in Task 2)*
5. **Grace-period boundary & compliant-student suppression in arrears**: An installment due `2026-10-01` with `grace_days = 5` is `within_grace` (not overdue) on `2026-10-06` and `overdue` on `2026-10-07`; students with 0 overdue installments are excluded from BOTH `"الأقساط المتأخرة"` AND existing per-type arrears reports/letters (and students with partial overdue amounts are capped in per-type arrears). *(Pinned in Task 2, Task 6 & Task 8)*

---

## Schema & API Contract Summary

### Database Tables

| Table | Key Columns & Indexes |
| --- | --- |
| `installment_plans` | `id`, `student_id` (FK cascade), `academic_year` (string), `status` (`active`\|`cancelled`), `active_scope` (nullable unique string `"{$student_id}\|{$academic_year}"` when active, `null` when cancelled), `schedule_type` (`weekly`\|`monthly`\|`per_semester`), `generation_mode` (`count`\|`fixed_amount`), `first_payment_date` (date), `down_payment_amount` (decimal 10,2 default `0`), `grace_days` (unsignedSmallInteger default `0`), `total_scheduled_amount` (decimal 10,2), `baseline_remaining_amount` (decimal 10,2), `payments_watermark_id` (unsignedBigInteger nullable), `notes` (text nullable), `created_by` (FK `users` nullOnDelete), `cancelled_at` (timestamp nullable), `cancelled_by` (FK `users` nullOnDelete), `timestamps`. Index: `['student_id', 'academic_year', 'status']`. |
| `installments` | `id`, `installment_plan_id` (FK cascade), `sequence` (unsignedSmallInteger), `due_date` (date), `amount` (decimal 10,2), `paid_amount` (decimal 10,2 default `0`), `paid_at` (date nullable), `notes` (string nullable), `timestamps`. Indexes: `['installment_plan_id', 'due_date', 'sequence']`, `['due_date', 'paid_amount']`. |
| `installment_payment_batches` | `id`, `installment_plan_id` (FK cascade), `student_id` (FK cascade), `academic_year` (string), `total_amount` (decimal 10,2), `payment_date` (date), `is_down_payment` (boolean default `false`), `recipient_id` (FK `users` nullOnDelete), `notes` (text nullable), `timestamps`. |
| `installment_allocations` | `id`, `installment_plan_id` (FK cascade), `installment_id` (FK cascade), `payment_id` (FK cascade), `amount` (decimal 10,2), `timestamps`. Unique: `['installment_id', 'payment_id']`. Indexes: `['installment_plan_id', 'payment_id']`, `'payment_id'`. |
| `payments` *(modified)* | Add nullable `installment_payment_batch_id` FK (`constrained('installment_payment_batches')->nullOnDelete()`). |

### API Endpoints

| Method & Path | Middleware | Purpose |
| --- | --- | --- |
| `GET /api/students/{student}/installment-plan` | `auth:sanctum`, `authorization:update payments` | Get live student payment summary, active plan (with statuses/drift/batches), and cancelled history (`academic_year` required) |
| `POST /api/students/{student}/installment-plan/preview` | `auth:sanctum`, `authorization:update payments` | Generate non-persisted preview schedule rows from inputs |
| `POST /api/students/{student}/installment-plan` | `auth:sanctum`, `authorization:update payments` | Create active plan, optional immediate down payment batch, watermark capture, and initial rows |
| `PUT /api/installment-plans/{plan}/installments` | `auth:sanctum`, `authorization:update payments` | Inline-edit/add/remove unpaid or partial rows, update `grace_days`/`notes`, re-sequence & reconcile |
| `POST /api/installment-plans/{plan}/rebalance` | `auth:sanctum`, `authorization:update payments` | Resolve fee drift via `spread` or `append` |
| `POST /api/installment-plans/{plan}/regenerate` | `auth:sanctum`, `authorization:update payments` | Freeze paid/partial rows and rebuild remaining schedule |
| `POST /api/installment-plans/{plan}/cancel` | `auth:sanctum`, `authorization:update payments` | Cancel plan (`status='cancelled'`, `active_scope=null`), keeping all payments intact |
| `POST /api/installment-plans/{plan}/payments` | `auth:sanctum`, `authorization:update payments` | Collect unified payment (auto-split into typed `Payment` rows, FIFO reconcile, return batch receipt) |
| `GET /api/installment-plans/{plan}/pdf` | `auth:sanctum`, `authorization:update payments` | Printable Parent Schedule / Agreement PDF (`{uuid, preview_url}`) |
| `GET /api/installment-payment-batches/{batch}` | `auth:sanctum`, `authorization:update payments` | Fetch unified batch receipt payload with allocated fee-type breakdown |
| `GET /api/reports/payments/installments/collections` | `auth:sanctum`, `authorization:view payment-reports` | Collections Tracker JSON (`bucket`, filters, `summary`), `?export=pdf`, or `?export=excel` |
| `GET /api/reports/payments/guardian-dues` *(extended)* | `auth:sanctum`, `authorization:view payment-reports` | Includes `installment_plan` on each child (`null` if none) in JSON and PDF |
| `GET /api/reports/students/payments/arrears` *(extended)* | `auth:sanctum`, `authorization:view student-reports` | Supports `type=الأقساط المتأخرة` (+ `include_inactive`), and suppresses/caps compliant active-plan students in per-type mode |
| `POST /api/reports/students/payments/arrears-letters` *(extended)* | `auth:sanctum`, `authorization:view student-reports` | Passes `includePayments: true`; supports `type=الأقساط المتأخرة` and suppresses compliant active-plan students |

---

## Tasks

### Task 1: Database Migrations, Enums & Eloquent Models

**Files:**
- Create: `app/Enums/InstallmentScheduleType.php`
- Create: `app/Enums/InstallmentGenerationMode.php`
- Create: `app/Enums/InstallmentStatus.php`
- Create: `database/migrations/2026_12_31_000001_create_installment_plans_table.php`
- Create: `database/migrations/2026_12_31_000002_create_installments_table.php`
- Create: `database/migrations/2026_12_31_000003_create_installment_payment_batches_table.php`
- Create: `database/migrations/2026_12_31_000004_create_installment_allocations_table.php`
- Create: `database/migrations/2026_12_31_000005_add_installment_payment_batch_id_to_payments_table.php`
- Create: `app/Models/InstallmentPlan.php`
- Create: `app/Models/Installment.php`
- Create: `app/Models/InstallmentPaymentBatch.php`
- Create: `app/Models/InstallmentAllocation.php`
- Modify: `app/Models/Payment.php`
- Modify: `app/Models/Student.php`
- Test: `tests/Feature/InstallmentSchemaTest.php`

**Interfaces:**
- Consumes: `App\Traits\LogsActivityInArabic`, `App\Models\Student`, `App\Models\Payment`, `App\Models\User`
- Produces:
  - `InstallmentScheduleType`: `Weekly = 'weekly'`, `Monthly = 'monthly'`, `PerSemester = 'per_semester'`, plus `label(): string` (`'أسبوعي'`, `'شهري'`, `'فصلي (كل ترم)'`).
  - `InstallmentGenerationMode`: `Count = 'count'`, `FixedAmount = 'fixed_amount'`, plus `label(): string` (`'حسب عدد الأقساط'`, `'حسب قيمة القسط الثابتة'`).
  - `InstallmentStatus`: `Paid = 'paid'`, `Overdue = 'overdue'`, `DueToday = 'due_today'`, `WithinGrace = 'within_grace'`, `Partial = 'partial'`, `Upcoming = 'upcoming'`, plus `label(): string` (`'مسدد'`, `'متأخر'`, `'مستحق اليوم'`, `'ضمن فترة السماح'`, `'مسدد جزئياً'`, `'قادم'`).
  - `InstallmentPlan`: relations `student()`, `installments()`, `paymentBatches()`, `allocations()`, `creator()`, `canceller()`; scope `active()`; static helper `activeScopeKey(int $studentId, string $academicYear): string`; casts for enums, dates, decimals, integers.
  - `Installment`: relations `plan()`, `allocations()`; casts for `due_date`/`paid_at` (`date`), `amount`/`paid_amount` (`decimal:2`), `sequence` (`integer`).
  - `InstallmentPaymentBatch`: relations `plan()`, `student()`, `recipient()`, `payments()`; casts for `payment_date` (`date`), `total_amount` (`decimal:2`), `is_down_payment` (`boolean`).
  - `InstallmentAllocation`: relations `plan()`, `installment()`, `payment()`; cast `amount` (`decimal:2`).
  - `Payment`: add `'installment_payment_batch_id'` to `$fillable` and `installmentPaymentBatch(): BelongsTo`.
  - `Student`: add `installmentPlans(): HasMany` and `activeInstallmentPlanFor(string $academicYear): HasOne`.

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentSchemaTest.php`**

  Assert:
  - Creating two `InstallmentPlan` rows with identical `student_id`, `academic_year`, `status = 'active'`, and `active_scope = InstallmentPlan::activeScopeKey($student->id, '2098/2099')` throws `Illuminate\Database\QueryException` (unique constraint violation).
  - Setting the first plan's `status = 'cancelled'` and `active_scope = null` allows inserting a second active plan for the same `(student_id, academic_year)`.
  - `Payment::create(...)` with `installment_payment_batch_id` resolves `$payment->installmentPaymentBatch` and `$batch->payments`.
  - `Student::activeInstallmentPlanFor('2098/2099')` returns only the active plan for that year.
  - Enum labels return exact Arabic strings (`InstallmentScheduleType::PerSemester->label() === 'فصلي (كل ترم)'`, `InstallmentStatus::WithinGrace->label() === 'ضمن فترة السماح'`).
  - Deleting a `Payment` cascades removal of its `InstallmentAllocation` rows.

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentSchemaTest.php`
  Expected: FAIL (class/table not found).

- [ ] **Step 3: Create the 3 enums, 5 migrations, and 4 models, and update `Payment.php` and `Student.php`**

  - Follow the exact column definitions and indexes from **Schema & API Contract Summary**.
  - Include `use LogsActivityInArabic;` on `InstallmentPlan`, `Installment`, `InstallmentPaymentBatch`, and `InstallmentAllocation`.
  - In `InstallmentPlan::activeScopeKey(int $studentId, string $academicYear): string`, return `"{$studentId}|{$academicYear}"`.
  - Run migrations against the testing database before re-running the test (use `DatabaseTransactions`, matching `GuardianDuesServiceTest.php`).

- [ ] **Step 4: Run migrations and tests to verify pass**

  Run: `php artisan migrate --env=testing && php artisan test tests/Feature/InstallmentSchemaTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Enums/Installment*.php app/Models/Installment*.php app/Models/Payment.php app/Models/Student.php database/migrations/2026_12_31_*.php tests/Feature/InstallmentSchemaTest.php
  git commit -m "feat(installments): add schema migrations, enums, and Eloquent models"
  ```

---

### Task 2: Pure Schedule Generator & Status Engine (`InstallmentScheduleGenerator`)

**Files:**
- Create: `app/Services/Installment/InstallmentScheduleGenerator.php`
- Test: `tests/Unit/InstallmentScheduleGeneratorTest.php`

**Interfaces:**
- Consumes: `App\Enums\InstallmentScheduleType`, `App\Enums\InstallmentGenerationMode`, `App\Enums\InstallmentStatus`, `Carbon\Carbon`
- Produces:
  - `generate(float $totalAmount, string $firstPaymentDate, InstallmentScheduleType $scheduleType, InstallmentGenerationMode $mode, ?int $count = null, ?float $fixedAmount = null, ?string $secondSemesterDate = null): array`
    - Returns list of `['sequence' => int, 'due_date' => 'Y-m-d', 'amount' => float]`.
  - `nextDueDate(string $lastDueDate, InstallmentScheduleType $scheduleType, ?int $anchorDay = null): string`
    - Returns `'Y-m-d'`.
  - `computeStatus(float $amount, float $paidAmount, Carbon $dueDate, int $graceDays, ?Carbon $asOf = null): InstallmentStatus`
  - `isPartiallyPaid(float $amount, float $paidAmount): bool`

- [ ] **Step 1: Write the failing unit test `tests/Unit/InstallmentScheduleGeneratorTest.php`**

  Assert:
  - Monthly anchor clamping: `generate(4000, '2026-01-31', Monthly, Count, count: 4)` yields dates `['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30']` and amounts `[1000.0, 1000.0, 1000.0, 1000.0]`.
  - Leap-year clamping: `generate(2000, '2028-01-31', Monthly, Count, count: 2)` yields `['2028-01-31', '2028-02-29']`.
  - Cent-exact rounding: `generate(1000.00, '2026-10-01', Monthly, Count, count: 3)` yields amounts `[333.33, 333.33, 333.34]` summing exactly to `1000.00`.
  - Weekly cadence: `generate(300, '2026-10-01', Weekly, Count, count: 3)` yields dates `['2026-10-01', '2026-10-08', '2026-10-15']`.
  - Per-semester default: `generate(2000, '2026-09-15', PerSemester, Count)` defaults to 2 rows `['2026-09-15', '2027-01-15']`; passing `secondSemesterDate: '2027-02-01'` uses `'2027-02-01'` for row 2.
  - Fixed-amount mode: `generate(1000, '2026-10-01', Monthly, FixedAmount, fixedAmount: 300)` yields 4 rows with amounts `[300.0, 300.0, 300.0, 100.0]`.
  - Runaway guard: `generate(50000, '2026-10-01', Weekly, FixedAmount, fixedAmount: 1)` throws `\InvalidArgumentException` (max `120` installments).
  - Invalid inputs (`totalAmount <= 0`, `count < 1`, `fixedAmount <= 0`) throw `\InvalidArgumentException`.
  - Status boundary matrix for `amount = 1000, dueDate = 2026-10-01, graceDays = 5`:
    - `paidAmount = 1000` on any date → `InstallmentStatus::Paid`
    - `paidAmount = 0`, `asOf = 2026-09-30` → `Upcoming`
    - `paidAmount = 200`, `asOf = 2026-09-30` → `Partial`
    - `paidAmount = 0`, `asOf = 2026-10-01` → `DueToday`
    - `paidAmount = 0`, `asOf = 2026-10-06` → `WithinGrace`
    - `paidAmount = 200`, `asOf = 2026-10-06` → `WithinGrace` (and `isPartiallyPaid(1000, 200) === true`)
    - `paidAmount = 0`, `asOf = 2026-10-07` → `Overdue`
    - `paidAmount = 200`, `asOf = 2026-10-07` → `Overdue` (and `isPartiallyPaid(1000, 200) === true`)

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Unit/InstallmentScheduleGeneratorTest.php`
  Expected: FAIL (class not found).

- [ ] **Step 3: Implement `InstallmentScheduleGenerator`**

  Algorithms to preserve verbatim:
  - Operate in integer cents (`(int) round($amount * 100)`).
  - For `Monthly`, compute `$target = $start->copy()->startOfMonth()->addMonths($i); $day = min($anchorDay, $target->daysInMonth); $target->day($day)->toDateString()`.
  - For `Weekly`, `$start->copy()->addDays(7 * $i)->toDateString()`.
  - For `PerSemester`: default `$count = 2` when `$mode === Count && $count === null`; row 0 is `$firstPaymentDate`; row 1 uses `$secondSemesterDate` if non-empty, otherwise clamps `$firstPaymentDate` + 4 months; rows `>= 2` clamp row `i - 1` + 4 months using the anchor day of row 1 (or row 0 if no override).
  - `Count` mode: `$base = intdiv($totalCents, $count); $remainder = $totalCents - ($base * $count);` last row gets `$base + $remainder`.
  - `FixedAmount` mode: loop emitting `min($fixedCents, $remainingCents)` until `$remainingCents === 0`; throw `\InvalidArgumentException` if row count would exceed `120`.
  - `computeStatus()` precedence: `Paid` (`$paidAmount + 0.001 >= $amount`) → `Overdue` (`$asOf->gt($dueDate->copy()->addDays(max(0, $graceDays)))`) → `DueToday` (`$asOf->isSameDay($dueDate)`) → `WithinGrace` (`$asOf->gt($dueDate)`) → `Partial` (`$paidAmount > 0.001`) → `Upcoming`. Compare normalized `startOfDay()` copies.

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Unit/InstallmentScheduleGeneratorTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Services/Installment/InstallmentScheduleGenerator.php tests/Unit/InstallmentScheduleGeneratorTest.php
  git commit -m "feat(installments): add pure schedule generator and status engine"
  ```

---

### Task 3: Waterfall Reconciliation & Priority Auto-Allocation (`InstallmentAllocationService` + `PaymentObserver`)

**Files:**
- Create: `app/Services/Installment/InstallmentAllocationService.php`
- Modify: `app/Observers/PaymentObserver.php`
- Test: `tests/Feature/InstallmentAllocationServiceTest.php`

**Interfaces:**
- Consumes: `App\Enums\PaymentType`, `App\Services\StudentPaymentsService`, `App\Models\InstallmentPlan`, `App\Models\Installment`, `App\Models\InstallmentPaymentBatch`, `App\Models\InstallmentAllocation`, `App\Models\Payment`
- Produces:
  - `PRIORITY_ORDER`: `[PaymentType::ADMINISTRATIVE, PaymentType::TUITION, PaymentType::BOOK, PaymentType::UNIFORM, PaymentType::ADDITIONAL, PaymentType::WITHDRAWAL]`
  - `collectPayment(InstallmentPlan $plan, float $amount, string $paymentDate, ?string $notes = null, bool $isDownPayment = false): InstallmentPaymentBatch`
  - `reconcilePlan(InstallmentPlan $plan): void`
  - `reconcileForStudentYear(int $studentId, string $academicYear): void`
  - `withoutObserverReconciliation(callable $callback): mixed`
  - `isObserverSuppressed(): bool`

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentAllocationServiceTest.php`**

  Assert:
  - Priority auto-split: student owes Admin `200`, Tuition `1000`, Books `300`, Uniform `150`, Extra Due `100` (total `1750`). Calling `collectPayment($plan, 550, '2026-10-05')` creates one `InstallmentPaymentBatch` (`total_amount = 550`) and 2 `Payment` rows: Admin `200` and Tuition `350`, both linked via `installment_payment_batch_id`.
  - Withdrawn student priority: `WITHDRAWAL` receives overflow only after Admin/Tuition/Books/Uniform/Extra Dues are satisfied.
  - Overpayment rejection: calling `collectPayment($plan, 1750.01, '2026-10-05')` throws `ValidationException` with Arabic message `'المبلغ المدفوع يتجاوز إجمالي المتبقي على الطالب'` and persists no batch or payment rows.
  - Watermark protection (Review Focus #1): a pre-plan `Payment` with `id <= payments_watermark_id` AND a payment batch with `is_down_payment = true` are NOT allocated to Installment #1 when `reconcilePlan($plan)` runs.
  - FIFO partial & spillover: plan has 3 installments of `500` each. Collecting `700` sets Installment #1 `paid_amount = 500, paid_at = '2026-10-05'`, Installment #2 `paid_amount = 200, paid_at = null`, Installment #3 `paid_amount = 0, paid_at = null`, and writes 2 `installment_allocations` rows (`500`, `200`).
  - Backdated normal payment & edit/delete (Review Focus #2): creating a normal `Payment` directly (`Payment::create(...)`) with `date = '2026-09-20'` (earlier than a prior post-watermark payment `'2026-10-05'`) triggers `PaymentObserver` and deterministically re-runs FIFO allocation ordered by `(date ASC, id ASC)`. Updating that payment's `value` or deleting it recalculates `paid_amount`, `paid_at`, and `installment_allocations` with zero stale rows.
  - Moving a `Payment` to a different `academic_year` or `student_id` via `update()` reconciles BOTH the old plan and the new plan.
  - Batch suppression: `collectPayment()` runs `reconcilePlan()` only once (not once per split `Payment` row).

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentAllocationServiceTest.php`
  Expected: FAIL (class not found).

- [ ] **Step 3: Implement `InstallmentAllocationService` and wire `PaymentObserver`**

  - Maintain `private static int $observerSuppressionDepth = 0;` with `try { ... } finally { self::$observerSuppressionDepth--; }` inside `withoutObserverReconciliation()`.
  - `collectPayment()`:
    - Wrap in `DB::transaction()`. Lock the `InstallmentPlan` row (`lockForUpdate()`). Reject if `$plan->status !== 'active'`.
    - Load `$student = $plan->student()->with('classroom')->firstOrFail()`.
    - Compute live per-type remaining via `StudentPaymentsService::getStudentPayments($student, $plan->academic_year)` and total remaining across `PRIORITY_ORDER` (skipping `WITHDRAWAL` if `! $student->withdrawn`).
    - Round `$amount` to 2 decimals; throw `ValidationException::withMessages(['value' => ['المبلغ المدفوع يتجاوز إجمالي المتبقي على الطالب']])` if `$amount > $totalRemaining + 0.001` or `$amount <= 0`.
    - Inside `withoutObserverReconciliation()`: create `InstallmentPaymentBatch` (`recipient_id = auth()->id()`), then walk `PRIORITY_ORDER` creating `Payment` rows for each positive slice (`level = $student->classroom?->level ?? $student->level ?? ''`, `date = $paymentDate`, `installment_payment_batch_id = $batch->id`).
    - Outside suppression: if `! $isDownPayment`, call `$this->reconcilePlan($plan)`.
  - `reconcilePlan(InstallmentPlan $plan)`:
    - Delete existing `InstallmentAllocation` rows for `$plan->id`.
    - Query eligible `Payment` rows: `student_id = $plan->student_id`, `academic_year = $plan->academic_year`, `id > ($plan->payments_watermark_id ?? 0)`, `whereDoesntHave('installmentPaymentBatch', fn ($q) => $q->where('is_down_payment', true))`, ordered by `date ASC, id ASC`.
    - Load `$plan->installments()->orderBy('due_date')->orderBy('sequence')->orderBy('id')->get()`.
    - Allocate FIFO in integer cents, tracking the last payment date that brought an installment to `paidCents >= amountCents` as `paid_at` (else `null`). Bulk-insert allocations and update changed installments.
  - `PaymentObserver`:
    - In `created`, `updated`, and `deleted`, return early if `InstallmentAllocationService::isObserverSuppressed()`.
    - Call `reconcileForStudentYear()` for current `(student_id, academic_year)`, and in `updated` also for original `(student_id, academic_year)` if either column changed.

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Feature/InstallmentAllocationServiceTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Services/Installment/InstallmentAllocationService.php app/Observers/PaymentObserver.php tests/Feature/InstallmentAllocationServiceTest.php
  git commit -m "feat(installments): add waterfall reconciliation and priority payment allocation"
  ```

---

### Task 4: Plan Lifecycle, Drift Detection, Rebalancing & Regeneration (`InstallmentPlanService`)

**Files:**
- Create: `app/Services/Installment/InstallmentPlanService.php`
- Test: `tests/Feature/InstallmentPlanServiceTest.php`

**Interfaces:**
- Consumes: `StudentPaymentsService`, `InstallmentScheduleGenerator`, `InstallmentAllocationService`, `InstallmentPlan`, `Installment`, `Payment`, `Student`, `User`
- Produces:
  - `getPlanSummary(Student $student, string $academicYear, ?Carbon $asOf = null): array`
    - Keys: `student_payments`, `actual_remaining`, `active_plan` (`null` or plan array with `id`, `status`, `schedule_type`, `schedule_type_label`, `generation_mode`, `first_payment_date`, `down_payment_amount`, `grace_days`, `total_scheduled_amount`, `baseline_remaining_amount`, `scheduled_unpaid`, `drift`, `is_paused`, `overdue_amount`, `overdue_count`, `next_installment`, `notes`, `installments[]`), `payment_batches[]`, `cancelled_plans[]`.
  - `previewSchedule(Student $student, string $academicYear, array $params): array`
  - `createPlan(Student $student, array $data, ?User $actor = null): array` — returns `['plan' => InstallmentPlan, 'down_payment_batch' => ?InstallmentPaymentBatch]`.
  - `updateInstallments(InstallmentPlan $plan, array $rows, ?int $graceDays = null, ?string $notes = null): InstallmentPlan`
  - `rebalancePlan(InstallmentPlan $plan, string $strategy, ?string $appendDueDate = null): InstallmentPlan` — `$strategy ∈ {'spread', 'append'}`.
  - `regenerateRemaining(InstallmentPlan $plan, array $params): InstallmentPlan`
  - `cancelPlan(InstallmentPlan $plan, ?User $actor = null): InstallmentPlan`

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentPlanServiceTest.php`**

  Assert:
  - Plan creation with upfront down payment (`مقدم`) (Review Focus #1): student owes `1200`. Calling `createPlan()` with `down_payment_amount = 200`, 2 installments of `500` creates a down payment batch of `200`, sets `payments_watermark_id` to the max ID of those down-payment rows, leaves Installment #1 and #2 at `paid_amount = 0`, and reduces live `actual_remaining` to `1000` with `drift = 0.0`.
  - Duplicate active plan rejection (Review Focus #3): second `createPlan()` for same `(student_id, academic_year)` throws `ValidationException` with message `'توجد خطة تقسيط نشطة بالفعل لهذا الطالب في هذا العام الدراسي'`.
  - Mismatched row sum rejection: rows summing to `900` when `actual_remaining - down_payment = 1000` throws `ValidationException`.
  - `down_payment_amount >= actual_remaining` throws `ValidationException`.
  - Mid-year drift detection: adding an `ExtraDue` of `300` after plan creation makes `getPlanSummary()` report `drift = 300.0` without mutating existing installments.
  - `rebalancePlan($plan, 'spread')`: spreads `+300` across editable unpaid/partial rows so `drift == 0.0`; reducing fees by `-400` and rebalancing with `spread` never sets a partially-paid row below its `paid_amount` (removes rows reduced to `0`).
  - `rebalancePlan($plan, 'append', '2027-03-01')`: appends one row of `300` due `'2027-03-01'`. Passing `append` when `drift <= 0` throws `ValidationException`.
  - `updateInstallments()`: blocks editing/deleting a fully-paid row and blocks lowering a partial row's `amount` below `paid_amount`; accepts editing due dates/amounts of unpaid rows and adding/removing unpaid rows, re-sorts by `due_date`, re-sequences `1..N`, and reconciles.
  - `regenerateRemaining()`: with row #1 paid (`500`), row #2 partial (`200/500`), row #3 unpaid (`500`), freezes row #1, shrinks row #2 to `amount = 200` (now `Paid`), deletes row #3, and builds new rows totaling live `actual_remaining` (`800`).
  - `cancelPlan()`: sets `status = 'cancelled'`, `active_scope = null`, `cancelled_at` non-null, `cancelled_by = $actor->id`, preserves all `payments` rows, and allows creating a fresh active plan afterwards.
  - Paused state: `is_paused === true` when student is `withdrawn` or `transferred_out`.

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentPlanServiceTest.php`
  Expected: FAIL (class not found).

- [ ] **Step 3: Implement `InstallmentPlanService`**

  - **Critical down-payment ordering inside `createPlan()` DB transaction:**
    1. Insert `InstallmentPlan` first (with `payments_watermark_id = null`, `active_scope = activeScopeKey(...)`, `baseline_remaining_amount = $liveRemaining - $downPayment`).
    2. If `$downPayment > 0`, call `$this->allocationService->collectPayment($plan, $downPayment, $data['down_payment_date'] ?? $data['first_payment_date'], $data['notes'] ?? null, isDownPayment: true)`.
    3. Capture `$watermark = Payment::where('student_id', $student->id)->where('academic_year', $academicYear)->max('id')` and update `$plan->payments_watermark_id = $watermark`.
    4. Insert `installments` rows sorted by `due_date ASC`, sequenced `1..N`.
    - Result: down payment is linked to the plan for receipt/history, never settles Installment #1, and pre-plan payments are also behind the watermark.
  - Catch `UniqueConstraintViolationException` / duplicate-key `QueryException` on `active_scope` and convert to `ValidationException` with `'توجد خطة تقسيط نشطة بالفعل لهذا الطالب في هذا العام الدراسي'`.
  - Keep `spread` rebalance cent-exact across editable rows while clamping each row's minimum to `paid_amount` cents (redistributing remaining negative delta across rows with slack; throwing `ValidationException` only if total `paid_amount` exceeds `actual_remaining`).

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Feature/InstallmentPlanServiceTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Services/Installment/InstallmentPlanService.php tests/Feature/InstallmentPlanServiceTest.php
  git commit -m "feat(installments): add plan lifecycle, drift detection, rebalance, and regeneration service"
  ```

---

### Task 5: Student Installment Plan API, Unified Receipt Endpoint, Printable Agreement PDF & Routes

**Files:**
- Create: `app/Http/Requests/Installment/PreviewInstallmentPlanRequest.php`
- Create: `app/Http/Requests/Installment/StoreInstallmentPlanRequest.php`
- Create: `app/Http/Requests/Installment/UpdateInstallmentsRequest.php`
- Create: `app/Http/Requests/Installment/RebalanceInstallmentPlanRequest.php`
- Create: `app/Http/Requests/Installment/RegenerateInstallmentPlanRequest.php`
- Create: `app/Http/Requests/Installment/CollectInstallmentPaymentRequest.php`
- Create: `app/Http/Resources/InstallmentPaymentBatchResource.php`
- Create: `app/Http/Controllers/InstallmentPlanController.php`
- Create: `resources/views/reports/installment_schedule.blade.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/InstallmentPlanEndpointTest.php`

**Interfaces:**
- Consumes: `InstallmentPlanService`, `InstallmentAllocationService`, `generateReportUUID()`, `Spatie\LaravelPdf\Facades\Pdf`
- Produces:
  - All 10 routes listed in **Schema & API Contract Summary** under `auth:sanctum` + explicit `middleware('authorization:update payments')` (placed OUTSIDE the implicit `Route::middleware(['authorization'])` group in `routes/api.php`).
  - `InstallmentPaymentBatchResource` returning `{ id, installment_plan_id, student_id, academic_year, total_amount, payment_date, is_down_payment, notes, recipient: { id, name } | null, allocations: [{ id, type, value, date }] }`.
  - PDF endpoint returns `{ uuid, preview_url }` using `resources/views/reports/installment_schedule.blade.php`.

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentPlanEndpointTest.php`**

  Assert:
  - Unauthenticated request to `GET /api/students/{student}/installment-plan?academic_year=2098/2099` returns `401`.
  - Authenticated user without `update payments` permission returns `403`.
  - Full lifecycle via HTTP: `preview` → `store` (with down payment) → `show` (verifies `active_plan`, `drift == 0`, `payment_batches` contains down payment) → `PUT /installments` → `POST /rebalance` (after adding an `ExtraDue`) → `POST /payments` (returns `201` with `InstallmentPaymentBatchResource` allocations breakdown) → `GET /installment-payment-batches/{batch}` → `GET /pdf` (returns `uuid`, `preview_url`, file saved on disk) → `POST /regenerate` → `POST /cancel`.
  - `POST /payments` exceeding remaining balance returns `422` with Arabic validation message.
  - Invalid `schedule_type`, missing `academic_year`, or `grace_days < 0` returns `422`.

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentPlanEndpointTest.php`
  Expected: FAIL (404 / routes not registered).

- [ ] **Step 3: Implement Form Requests, Resource, Controller, Agreement PDF view, and Routes**

  - Form Requests return Arabic `attributes()` matching existing requests (e.g., `StorePaymentRequest`).
  - `resources/views/reports/installment_schedule.blade.php` includes:
    - `<x-styles/>` and `<x-pdf-header><h3>جدول سداد الأقساط واتفاقية التقسيط</h3></x-pdf-header>`
    - Student & guardian header block (full name, reg #, NID, grade, classroom, academic year, `parentPhonesDisplay()`)
    - Financial summary (total required, exemptions, paid before plan / down payment, scheduled total, cadence label, grace days, remaining)
    - Schedule table (`م`, `تاريخ الاستحقاق`, `قيمة القسط`, `المدفوع`, `المتبقي`, `الحالة`, `ملاحظات`)
    - Standard Arabic commitment/terms paragraph + optional `$plan->notes`
    - Dual signature block (`توقيع ولي الأمر` / `توقيع مسؤول الحسابات` + date)
  - PDF generated via `Pdf::view('reports.installment_schedule', ...)->format('a4')->orientation(Orientation::Portrait)->footerView('components.pdf-footer')->margins(10, 5, 10, 5)->save(storage_path("app/$filePath"))`.
  - Register routes in `routes/api.php` outside `Route::middleware(['authorization'])`.

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Feature/InstallmentPlanEndpointTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Http/Requests/Installment/ app/Http/Resources/InstallmentPaymentBatchResource.php app/Http/Controllers/InstallmentPlanController.php resources/views/reports/installment_schedule.blade.php routes/api.php tests/Feature/InstallmentPlanEndpointTest.php
  git commit -m "feat(installments): add student plan API endpoints, batch receipt resource, and agreement PDF"
  ```

---

### Task 6: Collections Tracker Service, API, PDF & Excel Exports

**Files:**
- Create: `app/Services/Installment/InstallmentCollectionsService.php`
- Create: `app/Http/Requests/Installment/InstallmentCollectionsRequest.php`
- Create: `app/Http/Controllers/InstallmentCollectionsController.php`
- Create: `app/Exports/InstallmentCollectionsExport.php`
- Create: `resources/views/reports/installment_collections.blade.php`
- Create: `resources/views/reports/excel/installment_collections.blade.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/InstallmentCollectionsTest.php`

**Interfaces:**
- Consumes: `InstallmentPlan`, `Installment`, `InstallmentScheduleGenerator`, `Student`, `generateReportUUID()`
- Produces:
  - `GET /api/reports/payments/installments/collections` (`auth:sanctum`, `authorization:view payment-reports`)
  - Query params: `academic_year` (required), `bucket` (`overdue`\|`due_today`\|`due_this_week`\|`due_this_month`\|`all_unpaid`, default `overdue`), `language`, `level`, `grade`, `classroom`, `search`, `include_inactive` (boolean, default `false`), `as_of` (optional date for deterministic filtering/testing), `per_page` (default `25`), `export` (`pdf`\|`excel`).
  - JSON response: `{ data: [...], meta: { current_page, last_page, per_page, total }, summary: { overdue: {count, amount}, due_today: {count, amount}, due_this_week: {count, amount}, due_this_month: {count, amount} } }`.
  - Rolling week window: `due_this_week` matches `due_date BETWEEN as_of AND as_of + 6 days` (inclusive).

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentCollectionsTest.php`**

  Assert:
  - Requires authentication (`401`) and `view payment-reports` permission (`403`).
  - Grace-period boundary (Review Focus #5): installment due `2026-10-01` with `grace_days = 5` is NOT in `overdue` when `as_of=2026-10-06`, and IS in `overdue` when `as_of=2026-10-07`.
  - Bucket accuracy: separate installments in `overdue`, `due_today`, `due_this_week` (`+3 days`), and `due_this_month` (`+15 days`) appear in their expected buckets, and `summary` returns exact counts and remaining sums for all 4 buckets.
  - Withdrawn/transferred students are excluded by default (`include_inactive=false`) and returned with `is_paused: true` when `include_inactive=true`.
  - Filters (`level`, `grade`, `classroom`, `language`, `search`) scope results correctly; each row contains `parent_phones`, `installment_plan_id`, `sequence`, `due_date`, `amount`, `paid_amount`, `remaining`, `status`, `status_label`.
  - `?export=pdf` returns `{ uuid, preview_url }`.
  - `?export=excel` returns `200` with `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` content type.

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentCollectionsTest.php`
  Expected: FAIL (404 / class not found).

- [ ] **Step 3: Implement service, request, controller, Excel export, Blade views, and route**

  - Query `installments` joined with `installment_plans` (`status = 'active'`), `students`, and left-joined `classrooms`; eager-load `plan.student.parents`, `plan.student.guardian`, `plan.student.classroom` to prevent N+1 queries.
  - Use MySQL-compatible `DATE_ADD(installments.due_date, INTERVAL installment_plans.grace_days DAY) < ?` for `overdue` bucket filtering.
  - Register `Route::get('payments/installments/collections', ...)` inside `Route::prefix('/reports')` outside `students` group, with `middleware('authorization:view payment-reports')` (matching `guardian-dues`).
  - Match `ArrearsExport` RTL styling and `number_format(..., 2)` formatting in PDF view.

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Feature/InstallmentCollectionsTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Services/Installment/InstallmentCollectionsService.php app/Http/Requests/Installment/InstallmentCollectionsRequest.php app/Http/Controllers/InstallmentCollectionsController.php app/Exports/InstallmentCollectionsExport.php resources/views/reports/installment_collections.blade.php resources/views/reports/excel/installment_collections.blade.php routes/api.php tests/Feature/InstallmentCollectionsTest.php
  git commit -m "feat(installments): add collections tracker endpoint with PDF and Excel exports"
  ```

---

### Task 7: Guardian Dues Integration (Service, Endpoint & PDF Statement)

**Files:**
- Modify: `app/Services/GuardianDuesService.php`
- Modify: `resources/views/reports/guardian_dues.blade.php`
- Modify: `tests/Feature/GuardianDuesServiceTest.php`
- Modify: `tests/Feature/GuardianDuesEndpointTest.php`

**Interfaces:**
- Consumes: `InstallmentPlan`, `InstallmentScheduleGenerator`
- Produces:
  - Each item in `GuardianDuesService::getGuardianDues()['children']` keeps `id`, `name`, `grade`, `classroom`, `withdrawn`, `lines`, `total` unchanged and adds `'installment_plan' => ?array`.
  - When non-null: `{ id, schedule_type, schedule_type_label, grace_days, is_paused, drift, overdue_amount, overdue_count, installments: [{ sequence, due_date, amount, paid, remaining, status, status_label }] }`.

- [ ] **Step 1: Add failing assertions to `tests/Feature/GuardianDuesServiceTest.php` and `tests/Feature/GuardianDuesEndpointTest.php`**

  Assert:
  - Child without an active plan returns `'installment_plan' => null` and unchanged `lines`/`total`.
  - Child with an active plan returns BOTH fee-type `lines` AND populated `installment_plan` with `installments[]` ordered by `(due_date, sequence)`, accurate `overdue_amount`/`overdue_count`, and live `drift`.
  - Single-query batch load (no N+1 per child): loading plans uses `whereIn('student_id', $children->pluck('id'))`.
  - Endpoint JSON structure includes `installment_plan` on each child; PDF export succeeds (`200`, `{uuid, preview_url}`) when a child has an active plan.

- [ ] **Step 2: Run tests to verify new assertions fail**

  Run: `php artisan test tests/Feature/GuardianDuesServiceTest.php tests/Feature/GuardianDuesEndpointTest.php`
  Expected: FAIL (`installment_plan` key missing).

- [ ] **Step 3: Update `GuardianDuesService.php` and `resources/views/reports/guardian_dues.blade.php`**

  - Replace the `// installment seam` comment in `GuardianDuesService` with batch loading of active `InstallmentPlan`s (with `installments` ordered by `due_date, sequence`) keyed by `student_id`.
  - Compute statuses via `InstallmentScheduleGenerator::computeStatus()`, `drift = round($total['remaining'] - $scheduledUnpaid, 2)`, and `is_paused = (bool) ($student->withdrawn || $student->transferred_out)`.
  - In `guardian_dues.blade.php`, directly below each child's fee-type table, render a **"جدول الأقساط"** table (`رقم القسط`, `تاريخ الاستحقاق`, `المطلوب`, `المدفوع`, `المتبقي`, `الحالة`) when `!empty($child['installment_plan'])`, including a muted paused banner if `is_paused` is true.

- [ ] **Step 4: Run tests to verify pass**

  Run: `php artisan test tests/Feature/GuardianDuesServiceTest.php tests/Feature/GuardianDuesEndpointTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Services/GuardianDuesService.php resources/views/reports/guardian_dues.blade.php tests/Feature/GuardianDuesServiceTest.php tests/Feature/GuardianDuesEndpointTest.php
  git commit -m "feat(installments): display installment schedules in guardian dues and PDF statements"
  ```

---

### Task 8: Arrears Reports & Arrears Letters Integration

**Files:**
- Modify: `app/Traits/Requests/HasReportFilters.php`
- Modify: `app/Services/StudentReportService.php`
- Modify: `app/Http/Controllers/StudentReportController.php`
- Create: `app/Exports/OverdueInstallmentsExport.php`
- Create: `app/Exports/OverdueInstallmentsGroupedExport.php`
- Create: `resources/views/reports/overdue_installments.blade.php`
- Create: `resources/views/reports/overdue_installments_grouped.blade.php`
- Create: `resources/views/reports/excel/overdue_installments.blade.php`
- Create: `resources/views/reports/excel/overdue_installments_grouped.blade.php`
- Test: `tests/Feature/InstallmentArrearsReportTest.php`

**Interfaces:**
- Consumes: `InstallmentPlan`, `InstallmentScheduleGenerator`, `HasReportFilters`
- Produces:
  - Constant `StudentReportService::OVERDUE_INSTALLMENTS_TYPE = 'الأقساط المتأخرة'`
  - `HasReportFilters::baseReportFilters()` accepts `PaymentType` values OR `StudentReportService::OVERDUE_INSTALLMENTS_TYPE`, plus optional `include_inactive` boolean (normalized in `prepareForValidation()`).
  - `StudentReportService::getOverdueInstallmentStudentsGroupedByClassrooms(...)`: grouped classroom chunks with `overdue_amount`, `overdue_count`, `oldest_overdue_date`, `plan_total`, `plan_paid`.
  - `StudentReportService::getOverdueInstallmentsGroupedByGrade(...)`: grade/classroom aggregates for overdue installments.
  - Existing `StudentReportService::getStudentsByClassrooms(..., includePayments: true)` suppresses compliant active-plan students (`overdueRemaining <= 0`) and caps non-compliant active-plan students to `min($typeRemaining, $overdueRemaining)` (re-applying `$min` filter).
  - `StudentReportController::studentLetters()` passes `includePayments: true` when route name is `reports.students.payments.arrears-letters` (keeps `false` for plain `/letters`).

- [ ] **Step 1: Write the failing test `tests/Feature/InstallmentArrearsReportTest.php`**

  Assert (Review Focus #5):
  - Compliant active-plan student (owes `1000` annual tuition, but next installment is due next month / within grace period) is EXCLUDED from:
    - per-type Tuition arrears report (`type=مصروفات دراسية`),
    - per-type Tuition `arrears-letters`, AND
    - `type=الأقساط المتأخرة` arrears report & `arrears-letters`.
  - Non-compliant active-plan student (owes `1000` annual tuition, 1 installment of `300` is overdue past grace period):
    - appears in per-type Tuition arrears report capped at remaining `300` (NOT `1000`),
    - appears in `type=الأقساط المتأخرة` with `overdue_amount = 300`, `overdue_count = 1`.
  - Student without any active plan continues to appear in per-type Tuition arrears report with full annual remaining `1000` and does NOT appear in `type=الأقساط المتأخرة`.
  - Withdrawn/transferred active-plan student with overdue installments is excluded from `type=الأقساط المتأخرة` unless `include_inactive=true`.
  - Grouped PDF, ungrouped PDF, Excel exports, and `arrears-letters` PDF all return `200` for `type=الأقساط المتأخرة`.
  - Plain `POST /api/reports/students/payments/letters` still works without payment filtering.

- [ ] **Step 2: Run test to verify it fails**

  Run: `php artisan test tests/Feature/InstallmentArrearsReportTest.php`
  Expected: FAIL (`422` invalid type / compliant student not excluded).

- [ ] **Step 3: Implement `HasReportFilters`, `StudentReportService`, `StudentReportController`, and Overdue PDF/Excel exports**

  - In `StudentReportService::getStudentsByClassrooms()` after `$query->get()`, when `$includePayments` is true, batch-load active `InstallmentPlan`s (with `installments`) for `$students->pluck('id')` and `$academicYear`. For each student with an active plan, compute `$overdueRemaining` using `InstallmentScheduleGenerator::computeStatus()`; reject if `$overdueRemaining <= 0.0`, otherwise set `$capped = min(max(0, ($student->total_sum ?? 0) - ($student->paid_sum ?? 0)), $overdueRemaining)`, rewrite `$student->total_sum = ($student->paid_sum ?? 0) + $capped`, and reject if `$capped < ($min ?? 0)`.
  - In `StudentReportController::arrearsReport()`, branch on `$filters['type'] === StudentReportService::OVERDUE_INSTALLMENTS_TYPE` to call the new service methods and pick `overdue_installments(_grouped)` Blade view / Export class.
  - In `StudentReportController::studentLetters()`, check `$isArrearsLetters = $request->routeIs('reports.students.payments.arrears-letters')`; if `$filters['type'] === StudentReportService::OVERDUE_INSTALLMENTS_TYPE`, use `getOverdueInstallmentStudentsGroupedByClassrooms(...)`, else pass `includePayments: $isArrearsLetters`.
  - Match `arrears.blade.php` / `arrears_grouped.blade.php` / `ArrearsExport.php` formatting and RTL conventions.

- [ ] **Step 4: Run test to verify it passes**

  Run: `php artisan test tests/Feature/InstallmentArrearsReportTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add app/Traits/Requests/HasReportFilters.php app/Services/StudentReportService.php app/Http/Controllers/StudentReportController.php app/Exports/OverdueInstallments*.php resources/views/reports/overdue_installments*.blade.php resources/views/reports/excel/overdue_installments*.blade.php tests/Feature/InstallmentArrearsReportTest.php
  git commit -m "feat(installments): integrate overdue installments and suppression into arrears reports and letters"
  ```

---

### Task 9: Frontend Helpers, Unified Receipt (`InvoicePDF`), `CollectInstallmentModal` & Student Installments Page

**Files:**
- Create: `frontend/src/utils/helpers/installmentHelpers.js`
- Create: `frontend/src/utils/helpers/installmentHelpers.test.js`
- Modify: `frontend/src/components/reports/Invoice/InvoicePDF.jsx`
- Modify: `frontend/src/components/reports/Invoice/Invoice.module.css` *(only if minimal breakdown row styling is needed)*
- Create: `frontend/src/components/ui/CollectInstallmentModal/CollectInstallmentModal.jsx`
- Create: `frontend/src/components/ui/CollectInstallmentModal/styles.module.css`
- Create: `frontend/src/components/pages/Payments/StudentInstallments.jsx`
- Create: `frontend/src/components/pages/Payments/StudentInstallments.module.css`
- Modify: `frontend/src/components/ui/StudentPayments/StudentPayments.jsx`

**Interfaces:**
- Consumes: Task 5 API endpoints, `StudentDetailsLayout` outlet context (`{student, academicYear, setAcademicYear, user}`), `useSnackbar`, `useInvoiceModal`, `usePDFPreview`, `useConfirmModal` / `ConfirmModal`, `InputField`, `SelectField`, `toArabicNumerals`, `PaymentHelper`
- Produces:
  - `installmentHelpers.js`:
    - `SCHEDULE_TYPES` (`weekly`, `monthly`, `per_semester` with Arabic labels)
    - `GENERATION_MODES` (`count`, `fixed_amount` with Arabic labels)
    - `STATUS_META` (label + badge tone for `paid`, `overdue`, `due_today`, `within_grace`, `partial`, `upcoming`)
    - `COLLECTION_BUCKETS` (`overdue`, `due_today`, `due_this_week`, `due_this_month`, `all_unpaid`)
    - `sumRows(rows): number`
    - `hasRowSumMismatch(rows, expectedTotal): boolean` (tolerance `0.01`)
    - `canEditRow(row): boolean` (`paid_amount < amount`)
    - `minRowAmount(row): number` (`Number(row.paid_amount ?? 0)`)
    - `formatInstallmentDate(isoDate): string`
  - `InvoicePDF`: accepts optional `batch` prop (`InstallmentPaymentBatchResource`); when present, renders total batch amount, receipt batch reference `#`, and a fee-type breakdown table (`allocations[]`) on one unified receipt while keeping existing single-payment rendering 100% backwards-compatible.
  - `CollectInstallmentModal`: reusable modal used by both `StudentInstallments` and `InstallmentCollections`; submits `POST /installment-plans/{planId}/payments`, invalidates `['payments', studentId]`, `['payments', studentId, academicYear]`, `['installment-plan', studentId, academicYear]`, `['installment-collections']`, and opens `InvoicePDF` with the returned unified `batch`.
  - `StudentInstallments`: full student plan manager (Builder + Preview with count/fixed-amount/down-payment/grace-days/editable rows when no plan exists; Active Plan dashboard with paused badge, drift banner + `spread`/`append` rebalance buttons, inline row edit/add/delete, `إعادة جدولة المتبقي` regenerate modal, `إلغاء الخطة` cancel confirmation, `تحصيل قسط` button, `طباعة اتفاقية التقسيط` PDF button, payment batches history with `عرض الإيصال` unified receipt button, and cancelled plans accordion).
  - `StudentPayments.jsx`: fix `fees?.total?.exemptions ?? fees?.total?.exemption` and add an `إدارة الأقساط` link button to `/payments/${student.id}/installments` (when user has `update payments` permission).

- [ ] **Step 1: Write failing Vitest tests in `frontend/src/utils/helpers/installmentHelpers.test.js`**

  Assert:
  - `sumRows([{amount: '333.33'}, {amount: '333.33'}, {amount: '333.34'}])` equals `1000`.
  - `hasRowSumMismatch` returns `false` within `0.01` and `true` when delta is `0.05`.
  - `canEditRow` returns `false` when `paid_amount >= amount`, `true` when partial or unpaid.
  - `minRowAmount` returns exact numeric `paid_amount`.
  - `STATUS_META` contains Arabic labels for all 6 statuses including `within_grace`.

- [ ] **Step 2: Run Vitest to verify failure**

  Run: `cd frontend && npx vitest run src/utils/helpers/installmentHelpers.test.js`
  Expected: FAIL (module not found).

- [ ] **Step 3: Implement helpers, `InvoicePDF` unified receipt mode, `CollectInstallmentModal`, `StudentInstallments`, and `StudentPayments` link**

  - Use existing app components (`InputField`, `SelectField`, MUI `Button`, `Chip`, `Dialog`) and CSS variables (`--primary-text-color`, etc.) matching `GuardianDues.jsx` and `PaymentsTable.jsx`.
  - Ensure all query invalidations cover both `['payments', student.id]` and `['payments', student.id, academicYear]`, plus `['installment-plan', student.id, academicYear]` and `['installment-collections']`.

- [ ] **Step 4: Run Vitest to verify pass**

  Run: `cd frontend && npx vitest run src/utils/helpers/installmentHelpers.test.js`
  Expected: PASS.

- [ ] **Step 5: Commit**

  ```bash
  git add frontend/src/utils/helpers/installmentHelpers*.js frontend/src/components/reports/Invoice/ frontend/src/components/ui/CollectInstallmentModal/ frontend/src/components/pages/Payments/StudentInstallments* frontend/src/components/ui/StudentPayments/StudentPayments.jsx
  git commit -m "feat(frontend): add student installments page, unified receipt, and collect modal"
  ```

---

### Task 10: Frontend Collections Tracker, Guardian Dues Schedule Table, Arrears Picker, Routing & Full Verification

**Files:**
- Create: `frontend/src/components/pages/Payments/InstallmentCollections.jsx`
- Create: `frontend/src/components/pages/Payments/InstallmentCollections.module.css`
- Modify: `frontend/src/components/pages/Payments/GuardianDues.jsx`
- Modify: `frontend/src/components/pages/Payments/GuardianDues.module.css`
- Modify: `frontend/src/components/ui/PaymentsReportsPicker/PaymentsReportsPicker.jsx`
- Modify: `frontend/src/routes/payments.jsx`
- Modify: `frontend/src/components/ui/Sidebar/sidebarItems.test.js`

**Interfaces:**
- Consumes: Task 6, 7, 8 endpoints; `CollectInstallmentModal` & `installmentHelpers` from Task 9
- Produces:
  - Sidebar routes inside `مدفوعات التلاميذ` (`frontend/src/routes/payments.jsx`):
    - `/payments/installments` → `<PaymentsPage route="/payments/:id/installments" />` (`sidebar.title: "الأقساط"`, `action: "update payments"`)
    - `/payments/installment-collections` → `<InstallmentCollections />` (`sidebar.title: "متابعة الأقساط"`, `action: "view payment-reports"`)
    - `/payments/:id/installments` → `<StudentInstallments />` (`action: "update payments"`, `title: "إدارة الأقساط"`)
  - `GuardianDues.jsx`: renders the `جدول الأقساط` sub-table beneath each child's fee-type table when `child.installment_plan` is present (with paused badge and drift indicator).
  - `PaymentsReportsPicker.jsx`: appends `"الأقساط المتأخرة"` to the `reportType` dropdown, shows an `include_inactive` checkbox when `"الأقساط المتأخرة"` is selected, and maps `classroom: formData.classroom_id` inside `normalizeData()` so classroom-scoped arrears/overdue reports send the parameter name `HasReportFilters` expects.

- [ ] **Step 1: Update `frontend/src/components/ui/Sidebar/sidebarItems.test.js` with failing assertions for new payment sidebar links**

  Assert that under the `الحسابات` group → `payments` (`مدفوعات التلاميذ`) panel, links exist for `/payments/installments` (`الأقساط`, action `update payments`) and `/payments/installment-collections` (`متابعة الأقساط`, action `view payment-reports`).

- [ ] **Step 2: Run sidebar test to verify failure**

  Run: `cd frontend && npx vitest run src/components/ui/Sidebar/sidebarItems.test.js`
  Expected: FAIL (new links missing).

- [ ] **Step 3: Implement `InstallmentCollections.jsx`, update `GuardianDues.jsx`, `PaymentsReportsPicker.jsx`, and `routes/payments.jsx`**

  - `InstallmentCollections.jsx`:
    - Summary bucket cards (`متأخر`, `مستحق اليوم`, `مستحق هذا الأسبوع`, `مستحق هذا الشهر`) showing live counts & amounts and acting as clickable bucket filters.
    - Filters: academic year (default active year), level, grade, classroom, language, search (student/reg #/NID), and `include_inactive` checkbox (`تضمين المنسحبين والمحولين`).
    - Table columns: `رقم القيد`, `الطالب`, `الصف / الفصل`, `تليفون ولي الأمر`, `رقم القسط`, `تاريخ الاستحقاق`, `القيمة`, `المدفوع`, `المتبقي`, `الحالة`, `إجراءات` (`تحصيل` opens `CollectInstallmentModal`, `فتح الخطة` links to `/payments/:id/installments`).
    - Toolbar buttons: `طباعة PDF` (`?export=pdf` → `showPDFPreview`) and `تصدير Excel` (`?export=excel` → `useExport`).
  - `GuardianDues.jsx`: render `child.installment_plan.installments` table below the existing fee-type table using `STATUS_META` and `formatAmount`.
  - `PaymentsReportsPicker.jsx`: add `"الأقساط المتأخرة"` option and `include_inactive` toggle; normalize `classroom: formData.classroom_id` cleanly.

- [ ] **Step 4: Run full verification suite (backend, frontend tests, production build, graphify update)**

  Run:
  ```bash
  php artisan test && (cd frontend && npx vitest run && npm run build) && /home/abdelrahman/.local/share/uv/tools/graphifyy/bin/python -m graphify update .
  ```
  Expected: All Pest tests PASS, all Vitest tests PASS, Vite production build completes cleanly with zero errors, and `graphify-out/` updates.

- [ ] **Step 5: Commit**

  ```bash
  git add frontend/src/components/pages/Payments/InstallmentCollections* frontend/src/components/pages/Payments/GuardianDues* frontend/src/components/ui/PaymentsReportsPicker/PaymentsReportsPicker.jsx frontend/src/routes/payments.jsx frontend/src/components/ui/Sidebar/sidebarItems.test.js
  git commit -m "feat(frontend): add collections tracker, guardian dues schedule, arrears mode, and routing"
  ```

---

## Self-Review Checklist

- **Spec coverage:** Unified plan covering all remaining fees (Tasks 1, 3, 4); opt-in per `(student_id, academic_year)` with `active_scope` uniqueness (Task 1, 4); count-based & fixed-amount generation + weekly/monthly/per-semester (+4 months editable default) + down payment + per-plan `grace_days` + per-row editing (Tasks 2, 4, 9); priority auto-allocation (`Admin → Tuition → Books → Uniform → Extra Dues → Withdrawal`) + overpayment cap + FIFO waterfall + `PaymentObserver` sync + unified receipt batch (Tasks 3, 5, 9); mid-year drift banner & `spread`/`append` rebalance (Tasks 4, 9); regenerate remaining & cancel plan preserving history (Tasks 4, 9); withdrawn/transferred paused behavior (Tasks 4, 6, 7, 8, 9, 10); Guardian Dues web + PDF schedule (Tasks 7, 10); Arrears report/letters `"الأقساط المتأخرة"` + compliant-student suppression/capping (Tasks 8, 10); Collections Tracker with filters, quick Collect, PDF/Excel (Tasks 6, 10); Printable Schedule/Agreement PDF (Task 5); reused permissions (Tasks 5, 6, 10).
- **Review Focus:** All 5 high-risk edge cases (pre-plan/down-payment double-counting, backdated/edited/deleted payments, duplicate plans & overpayment races, month-end anchoring & cent rounding, grace boundary & compliant arrears suppression) are pinned to dedicated test assertions.
- **No placeholders:** Every file path, class/method signature, migration column, route, permission, and test expectation is concrete.
