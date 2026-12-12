# Ticket UI fixes, shop balance transfer, and goods taken back from a shop

Date: 2026-12-12

## Intent

1. **Ticket screens** (Apple-style design stays): stop the layout jumping when a ticket is submitted, make sure old tickets still open and read correctly, and remove anything left over from the old design. Check the browser console on every ticket screen.
2. **Shop balance transfer between salesmen.** A shop's credit sits on a per-salesman account. When a route changes or a salesman leaves, part or all of that shop's balance moves from salesman A to salesman B. Example: the shop owes A 100,000 and 30,000 moves to B, so A's account drops to 70,000 and B's account starts at 30,000. Both entries record why the transfer was made. This replaces the one-off data scripts used for the EBM moves.
3. **Goods taken back from a shop (credit return).** When a shop does not pay, the goods given on credit are taken back. Stock goes up by those goods, and the shop's balance with that salesman goes down by their value. Every stock and accounting table must stay in step, so stock reports update in real time.

## Goals

- Transfers and goods returns can be raised as **tickets**. Nothing changes until the ticket is approved, and full history is kept on the ticket and on the shop's statements.
- A **Settings** page lets the super admin make a transfer directly (password confirmed). It sits next to Customers and Opening Balances, and its history is shown on the same page.
- The **Stock Adjustment** screen gets the new "Goods taken back from shop" type as well, with the same shop and salesman fields.

## Non-goals and anti-goals

- No change to the general ledger for a transfer: all shop balances sit in one Debtors account, so moving from A to B is GL-neutral.
- A transfer must never create or remove money. The amount taken from A always equals the amount added to B, in one database transaction.
- A goods return must never update stock without the matching valuation layer and GL entry (no drift between the stock report and Stock In Hand).

## Decisions

### Balance transfer
- One shop per ticket: the shop, From salesman, To salesman, an amount (with a "Full balance" button), and a **required reason**.
- B's account for that shop is opened automatically if it does not exist.
- **Who:** a normal user (with a company / supplier) can only pick salesmen of their own company. Admins and super admins can transfer between salesmen of any company.
- **Booking:** two linked `adjustment`-type rows dated on approval day. A gets a credit row "Balance transferred to B — reason", and B gets a debit row "Balance received from A — reason". Both carry the ticket number as reference and point at each other. A's old history stays as it is.
- **At approval:** A's balance is checked again. A partial amount greater than A's current balance is blocked. "Full balance" moves whatever the balance is at that moment.
- Same salesman on both sides, or an amount of zero or less, is refused.

### Goods taken back from a shop
- Ticket fields: shop, salesman (whose account is reduced), warehouse, reason, and lines of product + batch + quantity + rate.
- **Rate:** fills in the batch selling price automatically and can be edited per line. The value is quantity × rate. *(Chosen by user.)*
- **Stock goes back to the warehouse chosen in the ticket.** *(Chosen by user.)*
- **On approval**, one transaction:
  1. A posted stock adjustment of new type `goods_return` is created automatically. It adds stock to the batch in that warehouse: current stock, batch quantity, a stock movement, a valuation layer at batch cost, and the inventory ledger, the same way existing positive adjustments do.
  2. The shop's account with that salesman gets a `return_credit` credit row for the total value.
  3. GL: Dr Sales / Cr Debtors at sale value; Dr Stock In Hand / Cr Cost of Goods Sold at batch cost. *(Chosen by user.)*
- **Value more than what the shop owes that salesman: blocked** at submit and again at approval. *(Chosen by user.)*
- The Stock Adjustment screen offers the same type. Posting it from there needs `stock-adjustment-post` and does the same three things.

### Permissions
- New permissions: `customer-balance-transfer` (Settings page, direct transfer) and the ticket types' apply-permissions. A transfer ticket needs `customer-balance-transfer`; a goods return ticket needs `stock-adjustment-post`.

## Approaches considered (transfer booking)

1. **Two linked adjustment rows (chosen):** supports full and partial transfers and keeps A's history readable.
2. Re-point A's whole account to B (what the data scripts did): only works for full transfers and hides that the balance was ever A's.
3. Journal entry Dr Debtors / Cr Debtors: adds GL noise with no effect, so it was rejected.

## Left to the builder

- Exact screen layout, following the existing ticket form and the Apple style partials.
- Test coverage: transfer (partial, full, over balance, company scoping, new account opening), goods return (stock, valuation, GL, shop balance, over-balance block), and both through ticket approval.
- Run and screenshot on the sample database dump, per the project rules.
