# Decisions: accounting and payroll standardisation

Choices made while building, where the request left room. **Confirm** marks the ones the owner or accountant should look at. The rules themselves are in `FINANCE_RULES.md`.

## Accounting core

| # | Decision | Why | Confirm |
|---|---|---|---|
| A1 | Posting dates can't be later than today, in the company's time zone (Asia/Karachi, a setting). | A salary could be paid in 2031 (fault 20). Post-dated cheques: keep the voucher as a draft until the date. | |
| A2 | Each financial year must be created before anything can be posted into it. | Catches mistyped years. | |
| A3 | A reversal is dated on or after the original, in an open month. A reversal can't itself be reversed: enter the document again. | Closed months keep their figures. | |
| A4 | Money leaving a foreign-currency account is valued at its average PKR cost. No revaluation at period end. | Simplest consistent method. A year-end revaluation may be required for the statutory accounts; it can be entered as a JV only against non-bank accounts, so tell us if it is needed. | Yes |
| A5 | Control accounts (receivables, payables, advances, loans, salaries payable) can't be used in manual vouchers. | Then the control account always equals the party ledgers. | |
| A6 | Opening balances are entered with an opening-balance voucher (OB), and as opening invoices or bills per customer or supplier. The typed opening balance on accounts and customers is no longer used. | It could be edited after use, which rewrote history (fault 4). | |
| A7 | The currency and the cash/bank type of an account can't change once it has entries. An account with a balance can't be deactivated. | Same reason. | |
| A8 | "Cash can never go negative" is checked on every closing daily balance from the posting date onwards, not between two entries of the same day. | The books hold dates, not times. | |
| A9 | Numbers are `CPV-2026-00001`: one series per type, never reset, the year is the document's own. | Numbers are never reused. | |

## Approval

| # | Decision | Why | Confirm |
|---|---|---|---|
| B1 | A second person must approve: not the one who entered the document, nor the last one who changed it. A setting, on by default. | Requested. **With only one finance user, turn it off or nothing can be posted.** | Yes |
| B2 | Changing an approved document needs "Return to draft" first, which removes the approval. | Otherwise an approval would cover something nobody saw. | |
| B3 | The Accountant role may enter, approve, post and reverse, and lock months. Only Admin may reopen a month or a year. | The second-person rule already stops anyone approving their own work. | Yes |

## Vouchers

| # | Decision | Why | Confirm |
|---|---|---|---|
| V1 | "Record expense" is the payment voucher form. The chosen account decides between CPV and BPV. | One screen to learn. | |
| V2 | The old Expense and Transfer entry screens are gone; their links open the voucher screen. Old expenses stay readable at the same address but can no longer be voided there. After the conversion, reverse their voucher instead. | One way to correct things. | |
| V3 | A contra between two accounts of the same currency must have equal amounts. Bank charges are a separate BPV. | Otherwise charges would disappear in the difference. | |
| V4 | Vouchers created by another document (receipt, loan, salary payment) can't be edited. Cancel and record again. | The document and its voucher can't disagree. | |
| V5 | Loan, advance and salary vouchers hide their amount and name from anyone without the "salary-figures.view" permission. | Requested. | |
