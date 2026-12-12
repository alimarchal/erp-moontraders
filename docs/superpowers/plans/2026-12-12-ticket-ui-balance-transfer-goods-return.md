# Ticket UI fixes, Shop Balance Transfer, Goods Taken Back — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Steady ticket screens, plus two new money-moving actions: moving a shop's balance from one salesman to another, and taking goods back from a shop against its credit. Both run through tickets (after approval) and through screens for privileged users.

**Architecture:** Two new services do the real work, and tickets, the Settings page and the Stock Adjustment screen all call them. `CustomerBalanceTransferService` writes two linked `adjustment` rows on the shop's per-salesman accounts plus a `customer_balance_transfers` record; the GL is untouched. Goods returns are stock adjustments of a new type `goods_return`: `StockAdjustmentService::postAdjustment` handles them with a goods-return journal and a `return_credit` row on the shop's account.

**Tech Stack:** Laravel 12 / PHP 8.4, Blade + Alpine (Apple-style partials in `resources/views/tickets/partials/apple.blade.php`), Pest, PostgreSQL in tests, MySQL in production.

**Spec:** `docs/superpowers/specs/2026-12-12-ticket-ui-balance-transfer-goods-return-design.md`

## Global Constraints

- The amount taken from salesman A always equals the amount added to salesman B, in one DB transaction. The GL is not touched by a transfer.
- A transfer always has a required reason. Same salesman on both sides is refused, and so is an amount of zero or less.
- A partial amount greater than A's balance is blocked at submit and again at approval. "Full" moves the balance as it stands at approval.
- B's account for the shop is opened automatically (`CustomerEmployeeAccount::generateAccountNumber()`).
- Normal users (a `supplier_id` and not `isTicketAdmin()`): both salesmen must belong to their supplier, and goods-return products must be that supplier's. Admins and super admins: any company.
- Goods return: the rate defaults to the batch `selling_price` and is editable per line. Stock goes into the warehouse chosen. GL: Dr Stock In Hand `1151` / Cr Cost of Goods Sold `5111` at batch cost, and Dr Sales `4110` / Cr Debtors `1111` at sale value. Blocked if the sale value is more than the shop's balance with that salesman.
- Migrations must run on both pgsql and MySQL (enum changes follow `2026_11_15_144229_add_cheque_bounce_to_customer_employee_account_transaction_types.php`).
- Follow `.ai/rules/general.md`: run and screenshot on the sample dump `database/backup/database.sql.gz`.
- Run `vendor/bin/pint --dirty --format agent` before each commit.

## Review Focus

1. Two approvers approve the same transfer ticket at once → only one transfer is written (ticket row lock plus account row lock).
2. The shop's balance with A changes between submit and approval (a recovery is posted) → partial over the new balance is refused with a clear message, and Full moves the new balance.
3. A normal user tampers with the form and posts another company's salesman or product → 422 / validation error, nothing written.
4. Goods return on a batch that is depleted, or not yet present in the chosen warehouse → the stock row is created or re-activated, and the valuation layer and Stock In Hand both go up by quantity × batch cost.
5. Old tickets of the seven existing types still open, edit and approve after the new types are added (the `match` statements are exhaustive).

---

### Task 1: Ticket screens — stop the jump on submit, check old tickets and the console

**Files:**
- Modify: `resources/views/tickets/form.blade.php`, `resources/views/tickets/partials/apple.blade.php`, `resources/views/tickets/partials/style.blade.php` (whatever the diagnosis points at)
- Test: `tests/Feature/TicketTest.php` (existing; must stay green)

- [ ] **Step 1:** Import the sample dump into local MySQL, run `php artisan migrate` and `php artisan db:sync-objects` (the name the rules give as `dbLsync-objects`; check with `php artisan list`), then serve the app with `php artisan serve`.
- [ ] **Step 2:** With a Playwright script in the scratchpad: log in, open `/tickets/create` for each of the 7 types, fill and submit. Record a screenshot every 100 ms around the submit and collect `console` errors and failed requests. Also open `/tickets`, a few old tickets of every type (show and edit), and `/tickets/help`.
- [ ] **Step 3:** Use superpowers:systematic-debugging on the jump: find what changes layout on submit (e.g. `submitting` swapping the button label width, `x-cloak` content flashing, validation block insertion, fonts or styles from the old UI loading late) and fix the cause, not the symptom.
- [ ] **Step 4:** Remove leftovers of the old UI that still load on ticket pages: unused stylesheet or script includes and classes overridden by `apple.blade.php`.
- [ ] **Step 5:** Re-run the Step 2 script: no visible movement on submit, zero console errors, and every old ticket renders. Run `php artisan test --compact tests/Feature/Ticket*` → PASS.
- [ ] **Step 6:** Commit "Keep ticket screens steady on submit and drop old UI leftovers".

### Task 2: Schema and permissions

**Files:**
- Create: migration `create_customer_balance_transfers_table_and_goods_return.php`, `app/Models/CustomerBalanceTransfer.php`, `database/factories/CustomerBalanceTransferFactory.php`
- Modify: `app/Models/StockAdjustment.php`, `app/Models/StockAdjustmentItem.php` (fillable/casts/relations), `app/Services/PermissionCatalog.php` (group `customer-balance-transfer` under "Partners & Stakeholders", label "Shop Balance Transfer")
- Test: `tests/Feature/CustomerBalanceTransferTest.php`

**Interfaces — Produces:**
- Table `customer_balance_transfers`: `id`, `transfer_number` (unique, `CBT-000001`), `transfer_date`, `customer_id`, `from_employee_id`, `to_employee_id`, `from_account_id`, `to_account_id`, `amount decimal(15,2)`, `is_full_balance bool`, `from_balance_before decimal(15,2)`, `reason text`, `ticket_id nullable`, `out_transaction_id`, `in_transaction_id`, `created_by`, timestamps.
- `stock_adjustments`: `adjustment_type` gains `goods_return`; new nullable `customer_id`, `employee_id`, `customer_transaction_id` (FK to `customer_employee_account_transactions`), `sale_value decimal(15,2)`.
- `stock_adjustment_items`: new nullable `sale_rate decimal(15,2)`.
- Permissions `customer-balance-transfer-list` and `customer-balance-transfer-create`, granted to `super-admin` and `admin`. Seed them the same way as `2026_10_06_100000_create_tickets_module.php`; `down()` removes them.
- `CustomerBalanceTransfer` relations: `customer()`, `fromEmployee()`, `toEmployee()`, `outTransaction()`, `inTransaction()`, `ticket()`, `creator()`.

- [ ] **Step 1:** Write test `it('adds the goods return type and transfer permissions')`: assert `Schema::hasColumns('customer_balance_transfers', [...])`, assert a `StockAdjustment` with `adjustment_type => 'goods_return'` saves, and assert `Permission::where('name','customer-balance-transfer-create')->exists()`.
- [ ] **Step 2:** Run `php artisan test --compact --filter="goods return type"` → FAIL.
- [ ] **Step 3:** Write the migration, model and factory with `php artisan make:migration` / `make:model -f`.
- [ ] **Step 4:** Run `php artisan migrate`, then the test again → PASS. Run `php artisan migrate:rollback --step=1 && php artisan migrate` → clean.
- [ ] **Step 5:** Commit.

### Task 3: `CustomerBalanceTransferService`

**Files:**
- Create: `app/Services/CustomerBalanceTransferService.php`
- Test: `tests/Feature/CustomerBalanceTransferTest.php`

**Interfaces — Produces:**
- `transfer(int $customerId, int $fromEmployeeId, int $toEmployeeId, ?float $amount, string $reason, User $user, ?Ticket $ticket = null): CustomerBalanceTransfer` — `$amount === null` means full balance. Locks A's account row, re-reads the balance, firstOrCreates B's account, and writes the out row (credit on A) and the in row (debit on B). Both rows: `transaction_type 'adjustment'`, `reference_number` = ticket number or transfer number, `transaction_date` today, descriptions `"Balance transferred to {B name} — {reason}"` / `"Balance received from {A name} — {reason}"`. Throws `ValidationException` (keys `amount`, `to_employee_id`, `from_employee_id`).
- `balance(int $customerId, int $employeeId): float`
- `assertEmployeesAllowed(User $user, int ...$employeeIds): void` — throws `ValidationException` when a normal user names another company's salesman.
- `shopsWithBalance(int $employeeId): Collection<int, array{customer_id:int, customer_code:string, customer_name:string, balance:float}>` — balance ≠ 0 only, sorted by name.

- [ ] **Step 1:** Write tests:
  - `partial transfer moves exactly the amount`: A = 100,000 via an `opening_balance` row → transfer 30,000 → A 70,000, B 30,000, one transfer row, `out_transaction_id` / `in_transaction_id` set, and GL `journal_entries` count unchanged.
  - `full transfer moves the whole balance and opens B's account`: B had no account → account exists, A = 0, B = 100,000, `is_full_balance` true.
  - `refuses more than the balance` (130,000 → `ValidationException` on `amount`, no rows written).
  - `refuses the same salesman, a zero amount and a missing reason`.
  - `company user cannot use another company's salesman` (user with `supplier_id` 1, employee with `supplier_id` 2 → exception). An admin can.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement the service with `DB::transaction` and `lockForUpdate` on A's account. Number with `CBT-` + zero-padded id.
- [ ] **Step 4:** Run → PASS.
- [ ] **Step 5:** Commit.

### Task 4: Settings page — direct transfer by super admin

**Files:**
- Create: `app/Http/Controllers/CustomerBalanceTransferController.php` (`index`, `create`, `store`, `shops`), `resources/views/customer-balance-transfers/index.blade.php`, `create.blade.php`
- Modify: `routes/web.php` (next to opening-customer-balances: `customer-balance-transfers` index/create/store; `GET customer-balance-transfers/salesmen/{employee}/shops` → `shops`, named `customer-balance-transfers.shops`), `resources/views/settings/index.blade.php` (row "Balance Transfers", description "Move a shop's balance between salesmen", `@can('customer-balance-transfer-list')`)
- Test: `tests/Feature/CustomerBalanceTransferTest.php`

**Interfaces:** consumes the Task 3 service. `store` validates `customer_id`, `from_employee_id`, `to_employee_id`, `amount` (nullable when `full` = 1), `reason` (required, max 1000) and `password` (checked with `Hash::check`, `throttle:password-confirm`). Middleware: `can:customer-balance-transfer-list` on index/shops, and `can:customer-balance-transfer-create` on create/store.

- [ ] **Step 1:** Write tests: an admin with the correct password transfers (redirect, success flash, rows written); a wrong password gives an error and nothing is written; a user without permission gets 403; `shops` returns JSON balances for the salesman; the index lists transfers, including ones made by tickets.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement. The form uses the ticket Apple style partials. Flow: From salesman → shop (filled from `shops`, with search and balance shown) → amount with a **Full** toggle → To salesman (A excluded) → reason → password. The submit button shows "Moving…" without changing its width.
- [ ] **Step 4:** Run → PASS.
- [ ] **Step 5:** Commit.

### Task 5: Ticket type "Shop Balance Transfer"

**Files:**
- Modify: `app/Enums/TicketType.php` (case `BalanceTransfer = 'balance_transfer'`, label "Shop Balance Transfer", short "Balance transfer", `applyPermission` → `customer-balance-transfer-create`, a description, and an icon), `app/Http/Requests/TicketRequest.php` (rules under `transfer.*`: `customer_id`, `from_employee_id`, `to_employee_id`, `full` bool, `amount` required unless full, `reason` required; `after()` hook checks the balance and company scope through the service), `app/Services/TicketService.php` (`syncItems` stores the payload plus a `balance_at_submit` snapshot; `resolveSupplierId` uses the From salesman's `supplier_id`; `approve` calls `applyBalanceTransfer(TicketItem $item, User $admin): string`, which calls `transfer(..., $ticket)` and returns "Transfer CBT-… done: Rs X from A to B."), `app/Http/Controllers/TicketController.php` (form data: salesmen the user may pick; password check also for this type; route `tickets/salesmen/{employee}/shops` reusing the service), `resources/views/tickets/form.blade.php`, `show.blade.php`, `partials/row-details.blade.php`, `partials/help-topics.blade.php` (Urdu section, RTL)
- Test: `tests/Feature/TicketBalanceTransferTest.php`

- [ ] **Step 1:** Write tests: a company user submits a transfer between their own salesmen → pending ticket, no money moved; approval moves it (A −30,000, B +30,000, transfer row linked to the ticket, ticket history "approved"); a second approval is refused; approval after the balance has dropped below the amount → error and the ticket stays pending; a company user posting another company's salesman → validation error; reject → nothing moved; the show page lists both salesmen, the shop, the amount and the reason.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement as listed above.
- [ ] **Step 4:** Run the new tests and `tests/Feature/Ticket*` → PASS.
- [ ] **Step 5:** Commit.

### Task 6: Goods return in `StockAdjustmentService`

**Files:**
- Create: `app/Services/GoodsReturnService.php`
- Modify: `app/Services/StockAdjustmentService.php`
- Test: `tests/Feature/GoodsReturnTest.php`

**Interfaces — Produces:**
- `GoodsReturnService::draft(array $data, User $user): StockAdjustment` — `$data`: `adjustment_date`, `warehouse_id`, `customer_id`, `employee_id`, `reason`, `notes?`, `items[]{product_id, stock_batch_id, quantity>0, rate>=0}`. It builds a draft `goods_return` adjustment. Each line has `system_quantity` = on hand in that warehouse, `actual_quantity` = on hand + quantity, `adjustment_quantity` = quantity, `unit_cost` = `TicketService::batchCost()`, `adjustment_value` = quantity × cost, `sale_rate` = rate and `uom_id` = the product's UOM. `sale_value` = Σ quantity × rate. Validates company scope and `sale_value` ≤ balance.
- `StockAdjustmentService::postAdjustment()` for a `goods_return` adjustment: locks the shop's account and re-checks the balance, processes the items as today, and writes a 4-line journal: Dr `1151` cost / Cr `5111` cost, and Dr `4110` sale_value / Cr `1111` sale_value, with the reference set to the adjustment number. It then writes a `return_credit` credit row of `sale_value` (description "Goods taken back — {adjustment number} — {reason}") and stores its id in `customer_transaction_id`. Missing accounts → exception → nothing posted.

- [ ] **Step 1:** Write tests: a shop owes 10,000 to A, 5 units are returned at rate 400 (batch cost 300) → batch on-hand +5, a valuation layer of 5 @ 300, the Stock In Hand balance +1,500, COGS −1,500, Sales −2,000, Debtors −2,000, A's balance with the shop 8,000, and a `return_credit` row linked. A return worth 12,000 → refused, nothing written. A depleted batch is re-activated. An invalid rate or quantity is rejected.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the new tests and `tests/Feature/StockAdjustment*` → PASS.
- [ ] **Step 5:** Commit.

### Task 7: Stock Adjustment screen — "Goods taken back from shop"

**Files:**
- Modify: `app/Http/Controllers/StockAdjustmentController.php` (`store`/`update` accept `goods_return` with `customer_id`, `employee_id` and per-line `sale_rate`, and build the draft through `GoodsReturnService::draft`; the show page displays shop, salesman, sale value and a link to the account entry), the stock adjustment create/edit/show views
- Test: `tests/Feature/GoodsReturnTest.php`

- [ ] **Step 1:** Write tests: create a goods return through `stock-adjustments.store`, then post with `stock-adjustments.post` → same effects as Task 6; a user without `stock-adjustment-post` cannot post.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run → PASS. **Step 5:** Commit.

### Task 8: Ticket type "Goods Taken Back"

**Files:**
- Modify: `app/Enums/TicketType.php` (case `GoodsReturn = 'goods_return'`, label "Goods Taken Back from Shop", `applyPermission` → `stock-adjustment-post`), `TicketRequest.php` (`goods_return.*` rules plus an `after()` check of the balance), `TicketService.php` (`applyGoodsReturn(TicketItem $item, User $admin): string` → `GoodsReturnService::draft` + `postAdjustment`, storing the adjustment id and number in the payload), `TicketController.php` (password check for this type too), the form/show/row-details views, and the Urdu help topics
- Test: `tests/Feature/TicketGoodsReturnTest.php`

- [ ] **Step 1:** Write tests: submit → nothing posted; approve with password → posted adjustment, stock and shop balance changed, ticket links to the adjustment; approve after the balance dropped → refused, ticket pending; a company user using another company's product → validation error.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run the new tests and `tests/Feature/Ticket*` → PASS. **Step 5:** Commit.

### Task 9: End-to-end check on the sample database

- [ ] **Step 1:** On the sample dump, use Playwright to drive every new button and screen: the Settings transfer (partial, full, wrong password), a transfer ticket (submit, approve, reject), a goods-return ticket and the Stock Adjustment goods return. Take screenshots at deviceScaleFactor 2 into the scratchpad, collect console errors (must be zero), and check the shop's statement for both salesmen, the stock report and the trial balance after each step.
- [ ] **Step 2:** Run the full ticket, stock adjustment and customer balance test files → PASS. Run `vendor/bin/pint --dirty --format agent`.
- [ ] **Step 3:** Push the branch `claude/wizardly-goldberg-ozeos9`.
