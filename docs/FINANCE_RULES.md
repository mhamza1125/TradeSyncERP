# Finance rules: as implemented

This is the single place these rules are written down. If you change a rule, change the code and this file in the same commit.

- Which accounts each document posts to, with worked examples: `docs/POSTING_MAP.md`
- The accounts: `docs/CHART_OF_ACCOUNTS.md`
- Payroll, loans and advances: `docs/PAYROLL_RULES.md`
- Why it works this way: `docs/DECISIONS.md`
- Converting the old cash book: `docs/GO-LIVE.md`

## 1. Double-entry

- The books are in PKR. Every journal has equal debits and credits. Balances are always calculated from journal lines (`BalanceService`).
- `App\Services\Accounting\PostingService` is the only code that creates journals. It refuses:
  - debits that don't equal credits, or fewer than two lines;
  - a group account or an inactive account;
  - a date in the future, or in a locked month;
  - a control account (receivables, payables, advances, loans, salaries payable) without its customer, supplier or employee;
  - an amount in another currency on a cash or bank account;
  - the same document posted twice (unique `posting_key`);
  - cash below zero, or a bank account below its overdraft limit, on the posting date **or any later date**.
- **Testing phase only:** an administrator can switch on deleting vouchers in Accounting Settings, for 30 days (`VoucherCleanup`). Remove it when real work starts.
- Otherwise a posted journal can't be changed or deleted, by any code. `reverse()` makes an equal and opposite journal with its own date and a reason.
- "Today" is the date in the company's time zone (Accounting settings), not the server's.

## 2. Documents

Invoices, credit notes, supplier bills, vouchers and payrolls move only through `DocumentWorkflow`:

`Draft → Approved → Posted → Reversed`, or `Cancelled` before posting.

- Only a draft can be edited. An approved document can be returned to draft.
- With the setting "second person must approve" (on by default), nobody can approve what they entered or last changed.
- The second person is a setting for each kind of document. Where it is off there is no approval step: a draft is posted directly ("Save & post" or "Post") with the `.post` permission alone.
- A draft is in no ledger or report. "Preview posting" and "Include drafts" on the reports show its effect first (`PostingPreview`).
- Each step has its own permission: `{document}.approve`, `.post`, `.reverse`. Returning to draft uses `.approve`; cancelling uses `.edit`.
- Each step locks the document's row and checks its state first, so a double click does nothing.
- Reversing a document also undoes what it settled. What depends on it must be reversed first.

## 3. Money

- Amounts are DECIMAL in the database and bcmath strings in PHP (`App\Services\Accounting\Money`). No floats.
- Every line stores its currency, foreign amount, exchange rate and PKR amount.
- A foreign bank account is kept in its own currency. Money leaves it at its average cost.
- An invoice or bill is cleared at its own rate. The difference to the money's value is exchange gain or loss.
- Different currencies are never added together. Reports in more than one currency have a line per currency.

## 4. Stored totals

`amount_paid`, `amount_due`, `amount_credited` and `status` on invoices and bills are calculated by `syncStatus()` from the posted settlements and credit notes. They are never typed. Tests compare them with the journals.

Overdue is worked out when shown: something is owed and the due date is before today.

## 5. Months and years

- A financial year has twelve months. Locking a month needs its checklist to be clean (Accounting → Financial Years). It also needs a cash count; a difference needs a note. An earlier open month gives a warning.
- Reopening needs `fiscal-periods.reopen` (Admin only by default) and a reason. A month of a closed year can't be reopened before the year is.
- Closing a year posts one closing entry to retained earnings. Reopening the year reverses it.

## 6. Numbers

- Every series comes from `App\Services\NumberSequenceService` (`number_sequences`, taken under a row lock) and is never reused. Gaps are possible when a save fails.
- `CPV BPV CRV BRV JV CTR OB` vouchers, `JE` journals, `CN` credit notes, `BILL` bills and `PAY` payrolls contain the year. Invoice numbers follow the pattern in Company Settings.
- Records converted from the old books are numbered `OLD-…`.

## 7. Old records

The tables `transactions`, `expenses`, `customer_payments`, `salary_runs`, `salary_run_lines` and `expense_heads` belong to the old cash book. They are kept to read. No code writes to them. `vouchers.legacy_ref` links a converted voucher to its old transaction. An invoice whose `doc_status` is empty has not been converted yet and can only be read.
