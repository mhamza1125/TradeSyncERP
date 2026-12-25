# Chart of accounts

For the accountant to approve. This is the list the system creates in a new installation (`ChartOfAccountsSeeder`). Names and codes can be changed on **Accounting → Chart of Accounts**.

## How it works

- **Groups** (bold) only give subtotals. Entries go to the lowest-level accounts.
- **An account that has entries can't be deleted.** Deactivate it instead, once its balance is zero.
- **"Kept per customer / supplier / employee"** marks a control account. Every line on it names a party, so its balance always equals the total of the party ledgers. Only invoices, receipts, bills, loans and payroll post to it, never a manual voucher.
- **Cash and bank accounts** are created under Accounting → Cash & Bank Accounts. Each gets its own ledger account automatically.
- **Old expense heads** become accounts under 5300 and keep their parents. A head with the same name as an account in the list (for example Rent) uses that account. A parent head that also had its own expenses becomes a group, and those expenses go to "<name> (general)" under it.
- **Automatic postings** use the accounts chosen under Accounting → Accounting Settings, not fixed codes.

## The list

| Code | Account | Type | Kept per | Use |
|---|---|---|---|---|
| 1000 | **Assets** | Asset | — |  |
| 1100 | **Cash** | Asset | — | Every cash account gets its own account here (1101, 1102 …). |
| 1200 | **Bank** | Asset | — | Every bank account gets its own account here (1201, 1202 …). |
| 1300 | **Receivables** | Asset | — |  |
| 1310 | Customer receivables | Asset | customer | What customers owe on issued invoices. |
| 1400 | **Staff loans and advances** | Asset | — |  |
| 1410 | Employee loans | Asset | employee | Money lent to staff, recovered from salary. |
| 1420 | Salary advances | Asset | employee | Salary paid before payday. |
| 1500 | **Other current assets** | Asset | — |  |
| 1510 | Withholding tax receivable | Asset | — | Tax a customer kept back and paid to the tax office in our name. It is claimed back in the tax return, so it is not a cost. |
| 1520 | Advances to suppliers | Asset | supplier | Paid to a supplier before their bill arrived. |
| 1530 | Deposits and prepayments | Asset | — |  |
| 1600 | **Fixed assets** | Asset | — |  |
| 1610 | Office and testing equipment | Asset | — |  |
| 1620 | Furniture and fixtures | Asset | — |  |
| 1630 | Vehicles | Asset | — |  |
| 1690 | Accumulated depreciation | Asset | — |  |
| 2000 | **Liabilities** | Liability | — |  |
| 2100 | **Payables** | Liability | — |  |
| 2110 | Supplier payables | Liability | supplier | Supplier bills not paid yet. |
| 2120 | Advances from customers | Liability | customer | Received from a customer without an invoice to settle. |
| 2130 | Salaries payable | Liability | employee | Approved net salaries not paid yet. |
| 2140 | Accrued expenses | Liability | — |  |
| 2200 | **Tax payable** | Liability | — |  |
| 2210 | Sales tax payable | Liability | — | Sales tax charged on invoices, owed to the tax office. |
| 2220 | Income and withholding tax payable | Liability | — | For the accountant to use by journal voucher. Nothing posts here by itself. |
| 2300 | Loans payable | Liability | — |  |
| 3000 | **Equity** | Equity | — |  |
| 3100 | Owner's capital | Equity | — |  |
| 3200 | Owner's drawings | Equity | — |  |
| 3300 | Retained earnings | Equity | — | Profit of closed years. The year-end entry posts here. |
| 3900 | Opening balance equity | Equity | — | Other side of opening balances. Should be moved to capital or retained earnings once the opening balances are agreed. |
| 4000 | **Income** | Income | — |  |
| 4100 | Inspection income | Income | — | Inspection services invoiced. |
| 4800 | Exchange gain / loss | Income | — | Gain (credit) or loss (debit) from a changed exchange rate. |
| 4900 | Other income | Income | — |  |
| 4910 | Payroll deductions kept | Income | — | Fines and other amounts kept from salaries. |
| 5000 | **Expenses** | Expense | — |  |
| 5100 | **Staff costs** | Expense | — |  |
| 5110 | Salaries | Expense | — |  |
| 5120 | Allowances | Expense | — |  |
| 5130 | Overtime | Expense | — |  |
| 5140 | Employee loans written off | Expense | — | Loans the company decided not to collect. |
| 5200 | **Finance costs** | Expense | — |  |
| 5210 | Bank charges | Expense | — | Bank and remittance charges. |
| 5220 | Customer deductions | Expense | — | Amounts a customer kept back and the company accepted. |
| 5230 | Bad debts | Expense | — | Invoices that will never be paid (by credit note). |
| 5300 | **General expenses** | Expense | — | The old expense heads are here, with their parents. Add new expense accounts here. |
| 5301 | Rent | Expense | — |  |
| 5302 | Electricity | Expense | — |  |
| 5303 | Petrol | Expense | — |  |
| 5304 | Maintenance | Expense | — |  |
| 5305 | Internet & Telecom | Expense | — |  |
| 5306 | Office Supplies | Expense | — |  |
| 5307 | Travel & Transport | Expense | — |  |
| 5308 | Miscellaneous | Expense | — |  |
| 5309 | Depreciation | Expense | — |  |

## Questions for the accountant

1. Is anything missing that you report on separately?
2. Should exchange gain and loss stay one account (4800), or be split into gain and loss?
3. Which account should bad debts and opening balance equity end up in?
