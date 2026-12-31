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
| B4 | Where the second approver is switched off there is no approval step: forms offer "Save & post", drafts have one "Post" button, only the "post" permission is needed, and no approver is recorded. | Requested. Before, the setting only allowed people to approve their own documents, so the extra click stayed. | |

## Vouchers

| # | Decision | Why | Confirm |
|---|---|---|---|
| V1 | "Record expense" is the payment voucher form. The chosen account decides between CPV and BPV. | One screen to learn. | |
| V2 | The old Expense and Transfer entry screens are gone; their links open the voucher screen. Old expenses stay readable at the same address but can no longer be voided there. After the conversion, reverse their voucher instead. | One way to correct things. | |
| V3 | A contra between two accounts of the same currency must have equal amounts. Bank charges are a separate BPV. | Otherwise charges would disappear in the difference. | |
| V4 | Vouchers created by another document (receipt, loan, salary payment) can't be edited. Cancel and record again. | The document and its voucher can't disagree. | |
| V5 | Loan, advance and salary vouchers hide their amount and name from anyone without the "salary-figures.view" permission. | Requested. | |
| V6 | The description of a voucher is optional. When it is empty, the ledger shows the line descriptions or account names, and the payee. | Requested: less repeated typing. | |
| V7 | A journal voucher can be entered as one line and an opposite account; the system adds the other side. A journal with only one side is still refused. | Requested. Double entry always needs both sides. | |
| V8 | The preview posts the draft for real inside a database transaction and undoes it, so it shows exactly what posting will do. Reports can include up to 200 drafts the same way; they are marked "including drafts, not final". | Requested. A separate calculation could differ from the real posting. | |

## Customers and suppliers

| # | Decision | Why | Confirm |
|---|---|---|---|
| C1 | An invoice posts when it is approved and posted ("issued"). Its payment status is calculated and can't be chosen. | Faults 7 and 8. | |
| C2 | A receipt is one document with one voucher (CRV or BRV). It has four amounts: what the customer sent, tax they withheld, other deductions, and bank charges. What is matched to invoices plus what is kept as an advance always equals sent + tax + deduction. | Nothing can go missing. | |
| C3 | A deduction is accepted only when the whole amount is matched to invoices, and only if someone types it. A part payment stays a part payment. | The old screen treated every unpaid rest as a "deduction". | |
| C4 | If the bank amount in PKR is typed, it must agree with amount × rate less charges within PKR 1.00. | A wrong rate would otherwise hide in exchange gain or loss. | |
| C5 | An invoice clears at its own rate and an advance is used at its average rate. The rest is exchange gain or loss. | Requested. | |
| C6 | Money can't be matched to an invoice dated later. Record it as an advance and use it on the invoice's date. | Otherwise a customer's balance would be wrong between the two dates. | |
| C7 | A credit note can't be more than what is still owed. To credit a paid invoice, reverse the receipt first. | Keeps every invoice between 0 and its total. | |
| C8 | `Supplier` meant the inspected factory everywhere. The same list now has two marks: "factory we inspect" (all existing records) and "we buy from them". Only the second can have bills. | A company that is both is entered once. | Yes |
| C9 | Purchase orders are in PKR, need a supplier, and post nothing. Bills made from an order can't add up to more than it. The old "Pay" button is gone. | Fault 11. | |
| C10 | No withholding tax or discount on supplier payments, and no supplier debit notes. Reverse the bill and enter it again. | Not asked for; can be added later. If you must deduct tax when paying suppliers, tell us. | Yes |
| C11 | A receipt or payment is corrected by cancelling (before posting) or reversing (after) and entering it again. | It is simpler than editing a document and its voucher together. | |
| C12 | The typed opening balance on a customer had no effect on anything and is no longer shown. Opening invoices replace it. Values other than zero are listed at conversion. | Fault 4. | |

## Reports and closing

| # | Decision | Why | Confirm |
|---|---|---|---|
| R1 | A month can be locked only after it has ended, with no draft or approved document left in it, a balanced trial balance, and control accounts that agree with the customer, supplier and employee ledgers. Unlocked earlier months are shown as a warning, not refused. | Requested checklist. | |
| R2 | Each cash account that holds money must be counted when the month is locked. A difference is allowed with a written reason and is kept, but posts nothing. Correct it with a voucher. | A count must not change the books by itself. | |
| R3 | Closing a year needs all twelve months locked and earlier years closed. One entry (type CLOSING) dated the last day of the year moves the profit to retained earnings. | Requested. | Yes |
| R4 | Reopening a year reverses that entry on the same date and unlocks only the last month. It uses the same permission as reopening a month (Admin only) and needs a reason. | Fewest permissions that keep it controlled. | |
| R5 | Profit and loss and expense reports leave closing entries out. The trial balance includes them and says so. The balance sheet shows unclosed profit as its own line. | A closed year still shows its income and expenses. | |
| R6 | The old cash, bank and customer ledger pages redirect to the new reports. Dashboard figures come from the journals, so they stay empty until the old data is converted. | One source for every figure. | |
| R7 | Reports open on screen up to 2,000 lines; the CSV (which opens in Excel) has them all. | Keeps pages fast. | |
| R8 | Without "salary-figures.view", employee names and the ledgers of loans, advances and salaries payable are hidden. Journals show one total per account, without the text. Exception: the journal listing, day book and cash book still show the amount of each voucher, without name or text, because they would not add up otherwise. Account totals stay visible. | Totals show no one's salary. If one person is paid alone, their amount can still be seen in the cash book. | Yes |
| R9 | The month in which the financial year starts can change until something is posted. Currency and type of a cash or bank account can change until it has a voucher. | Lets the owner correct the setup before the conversion. | |
| R10 | Customers and suppliers with invoices, bills, payments or orders can't be deleted, only made inactive. | Their ledger and open documents need them. | |

## HR and attendance

| # | Decision | Why | Confirm |
|---|---|---|---|
| H1 | Payroll always used `basic_salary`. The other column, `salary`, could be typed on the form but was never used or shown anywhere else. The basic became the first dated salary, starting on the joining date. Both old columns keep their values. Employees whose `salary` differs from their basic are listed at conversion. | Fault 21: we can't know what was meant by `salary`. | Yes |
| H2 | Department and designation are lists. Names that differ only in capitals or spaces became one entry; employees keep their original text until they are next edited. | No value is lost. | |
| H3 | A salary is dated and never edited. A change starts on the 1st of a month; only the first salary may start on the joining date. | One salary applies to a whole month. | |
| H4 | Leave days come only from approved leave requests, in the daily and in the monthly attendance. The monthly summary shows them but they can't be typed there. | Leave balances and pay can't disagree. | Yes |
| H5 | Paid leave can't be more than the balance. Use an unpaid leave type for the rest, or adjust the entitlement with a reason. The leave year starts in January (a setting). A new employee gets the full yearly entitlement unless it is adjusted. | Simplest standard rule. | Yes |
| H6 | Weekly off days and holidays inside a leave request aren't counted as leave. | Usual practice; some companies count them. | Yes |
| H7 | A half day counts as half a day of unpaid absence unless half a day of leave is approved for it. | | Yes |
| H8 | Starting examples: shift 09:00 to 17:00, Sunday off, 14 annual, 10 casual and 8 sick days, plus unpaid leave. All can be changed. | Examples, not legal advice. | Yes |
| H9 | Every attendance row stores its source ("manual"). A device import can fill the same tables with its own source. | Room for the ZKTeco import. | |
| H10 | The Lab Manager may enter attendance and leave requests but can't approve leave or see salaries. | They manage the team but had no finance role. | Yes |
| H11 | Late time of days already entered is recalculated when the shift or grace time is corrected, until the payroll is approved. Days outside employment don't count. | A wrong setting should not leave wrong deductions behind. | |
| H12 | Leave can't be approved for a month that already has a monthly attendance summary. Clear the summary first. | The summary may already count those days as absent, and they would be deducted twice. | |
| H13 | A machine file never changes days entered by hand, monthly summaries, approved leave or approved payrolls. Working days without a punch are marked absent unless the user unticks that box. | Agreed by the owner. Holidays and leave are entered first. | |
| H14 | A day with only one punch counts as worked. The half of the shift it falls in says whether the time in or the time out is missing, and it is noted on the day. Nobody is marked absent on a working day without any punch at all. | In the first real file 6% of the days had one punch, and on some days the company was closed. | |
| H15 | Of att2000.mdb only numbers, names and punches are read and kept. | It also holds fingerprints and passwords. | |

## Payroll, loans and advances

| # | Decision | Why | Confirm |
|---|---|---|---|
| P1 | Loans and salary advances are one list with a kind. Approving the loan means approving its payment voucher. | One approval, one document. | |
| P2 | Payroll takes everything scheduled up to its month and not yet recovered, never more than the balance. A missed instalment is due again the next month by itself. A skipped month moves to the end. An early repayment shortens the end of the schedule. | Fault 13. | |
| P3 | The last salary before a leaving date recovers the whole balance of loans and advances. | Usual practice. What the pay can't cover stays in the balance. | Yes |
| P4 | Joiners and leavers get basic pay and allowances for the calendar days they were employed ÷ the days in the month. | Fault 17. | Yes |
| P5 | The daily rate uses basic pay only. Absence and lateness can cost at most the month's basic pay, never the allowances. Someone away on every working day earns no basic pay. | Common practice; the owner may want allowances included. | Yes |
| P6 | An employee without any attendance for the month is paid as always present, with a warning on the payroll. | Attendance is entered by hand for now. | Yes |
| P7 | Deductions are taken in this order: absence, lateness, amounts brought forward, other deductions, advances, loans. When pay runs out, loans and advances stay in their balance and other deductions are carried forward. | Requested: pay is never negative. | Yes |
| P8 | An employee can be in one live payroll per month. A second payroll for the month takes only those who were missed. Months paid in an old salary sheet count as paid. | Fault 19. | |
| P9 | Approving fails if attendance, leave, salary, loans or rules changed since the last calculation. The same check runs again when it is posted. After approval, attendance, leave, salaries, and the joining and leaving dates that affect that month are locked. | What was approved is what gets posted. | |
| P10 | Salaries and loans are paid from PKR accounts only. A payment can't be dated before the payroll date. | One currency for salaries. | |
| P11 | A payroll can't be reversed while a payment of it stands, or after a later payroll took the amount it carried forward. Reverse those first. | Balances must stay true. | |
| P12 | Money kept from salaries for damage, fines and the like is credited to 4910 (other income). | The accountant may prefer to reduce salaries expense. | Yes |
| P13 | The old salary sheets can be read but not changed. Unpaid drafts among them can't be paid any more; make a payroll instead. | One way to pay salaries. | |
| P14 | All payroll and loan pages also need "salary-figures.view". | Salary figures have their own permission. | |
| P15 | An employee with payroll or loan records can't be deleted, only given a leaving date. | Their ledger must stay complete. | |
| P16 | Deductions for broken company rules (SOP) are recorded with a date, and the next payroll takes each one once. The rules and amounts are under HR Setup → Deduction rules. Three starting rules, agreed by the owner on examples: no uniform PKR 200, damaged goods PKR 1,000, left without permission half a day. They reduce pay after absence and lateness, never below zero, and are credited to 4910. | Requested. Check with an adviser which fines the labour law allows. | Yes |

## Data conversion

| # | Decision | Why | Confirm |
|---|---|---|---|
| D1 | Every old transaction becomes one voucher numbered OLD-(transaction number), with its date, creator and a link to the old record. The normal number series start clean. Invoices keep their number and row; their old status and amounts are kept beside the new ones. | Traceable, and safe to run twice. | |
| D2 | Account opening balances had no date. They are posted on the first day of the financial year of the oldest record, against Opening balance equity (3900). | The old books don't say when they started. | Yes |
| D3 | Whatever isn't certain is a question in a file. The real run saves nothing while a question is open. "skip" leaves a record out, and the comparison says so. | Requested: don't guess. | |
| D4 | Old invoices have no currency or rate, so both are asked for each, unless every payment of the invoice was in PKR. The payment's rate is only shown as a hint. | The rate on the invoice date may have been different. | Yes |
| D5 | In the old payments `received_fc` includes the withholding tax, and the bank amount was typed by hand. The bank keeps the typed amount, the tax and remittance charges go to their own accounts, and what is left is exchange difference. | Bank balances must not change. | Yes |
| D6 | More received than owed becomes a customer advance. A payment dated before its invoice becomes an advance that is used on the invoice date. A short payment is a question: still owed, or a deduction. | Faults 8 and 9. | |
| D7 | Voided records are kept as cancelled vouchers without a journal. | They never counted. | |
| D8 | Paid purchase orders become plain expenses, with the supplier named. What wasn't paid is listed, and becomes a debt only when a bill is entered. | An order alone owes nothing. | Yes |
| D9 | Old salary payments are posted to Salaries expense with the amount that was paid. Loans and advances typed on old salary sheets are listed, not posted. | No record shows that the money was lent. | Yes |
| D10 | Negative balances in the old history are copied and listed. All other checks stay on. | History is not changed. | |
| D11 | For money taken out of a foreign account, and for a date more than a year before the record was entered, the conversion asks. | The old screens showed "PKR" beside every amount, and one mistyped year would move all opening balances. | |
