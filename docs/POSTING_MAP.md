# Posting map

For the accountant to approve. It shows what each document writes to the books, with one worked example each. Amounts are PKR unless a currency is shown. The accounts named here are the defaults; they can be changed under Accounting → Accounting Settings.

**Nothing posts until the document is approved and posted.** A posted entry is never edited: it is reversed with a dated, equal and opposite entry and a reason.

## 1. Vouchers

| Voucher | Use | Debit | Credit |
|---|---|---|---|
| CPV, cash payment | Paid from a cash account | Each line's account | Cash account |
| BPV, bank payment | Paid from a bank account | Each line's account | Bank account |
| CRV, cash receipt | Received in cash | Cash account | Each line's account |
| BRV, bank receipt | Received in a bank | Bank account | Each line's account |
| JV, journal | Correction or accrual, no cash or bank | As entered | As entered |
| Contra | Moved between our own cash and bank accounts | Receiving account | Sending account |
| OB, opening balances | Balances on the first day | As entered | As entered; the difference goes to 3900 Opening balance equity |

**Example, CPV:** rent 50,000 and petrol 3,000 paid in cash.

| Account | Debit | Credit |
|---|---|---|
| 5301 Rent | 50,000 | |
| 5303 Petrol | 3,000 | |
| 1101 Main Cash | | 53,000 |

**Example, BRV:** the owner puts 500,000 into the bank. Dr 1201 Bank 500,000; Cr 3100 Owner's capital 500,000.

**Example, JV:** electricity of 12,000 used in June, billed in July. Dr 5302 Electricity 12,000; Cr 2140 Accrued expenses 12,000.

**Example, contra between currencies:** 100 USD, held in the books at 280, is sold and the PKR account receives 28,500.

| Account | Debit | Credit |
|---|---|---|
| 1201 PKR bank | 28,500 | |
| 1202 USD bank (100 USD) | | 28,000 |
| 4800 Exchange gain / loss | | 500 |

**Foreign-currency accounts:** money going out is valued at the average PKR cost of what the account holds. The difference from the day's rate is exchange gain or loss. Foreign balances are **not** revalued at month or year end (see `DECISIONS.md`).

## 2. Customers

**Issuing an invoice.** 1,000 USD at 280:

| Account | Debit | Credit |
|---|---|---|
| 1310 Customer receivables (1,000 USD) | 280,000 | |
| 4100 Inspection income | | 280,000 |

With sales tax, the tax part is credited to 2210 Sales tax payable instead of income.

**Receipt at another rate.** The same invoice is settled at 285:

| Account | Debit | Credit |
|---|---|---|
| 1201 Bank | 285,000 | |
| 1310 Customer receivables (1,000 USD) | | 280,000 |
| 4800 Exchange gain / loss | | 5,000 |

The invoice clears at its own rate. The 5,000 is exchange gain, not income.

**Receipt with tax and charges.** The same invoice: the customer keeps 10 USD withholding tax and 40 USD for a claim we accept. 950 USD arrives at 285, and the bank keeps 1,500:

| Account | Debit | Credit |
|---|---|---|
| 1201 Bank (950 × 285 − 1,500) | 269,250 | |
| 5210 Bank charges | 1,500 | |
| 1510 Withholding tax receivable (10 × 285) | 2,850 | |
| 5220 Customer deductions (40 × 285) | 11,400 | |
| 1310 Customer receivables (1,000 USD) | | 280,000 |
| 4800 Exchange gain / loss | | 5,000 |

**Advance.** The customer sends 500 USD at 285 without an invoice. Dr Bank 142,500; Cr 2120 Advances from customers 142,500.
**Using it** on an invoice issued at 280: Dr 2120 142,500; Cr 1310 140,000; Cr 4800 2,500.

**Credit note** of 100 USD on that invoice: Dr 4100 Inspection income 28,000; Cr 1310 28,000, at the invoice's rate. For an unpayable invoice, choose 5230 Bad debts instead of income.

## 3. Suppliers

**Bill** of 20,000 for repairs: Dr 5304 Maintenance 20,000; Cr 2110 Supplier payables 20,000. A purchase order alone posts nothing.

**Payment:** Dr 2110 20,000; Cr Bank 20,000 (a BPV).

**Advance to a supplier** of 5,000: Dr 1520 Advances to suppliers; Cr Cash (a CPV). Using it on a bill: Dr 2110 5,000; Cr 1520 5,000.

## 4. Employees

**Loan paid** of 60,000: Dr 1410 Employee loans; Cr Bank. **Salary advance** of 10,000: Dr 1420 Salary advances; Cr Cash.

**Payroll approved.** Salary 100,000, allowances 10,000, one unpaid day 3,333.33, loan instalment 5,000, advance recovered 10,000, fine 500:

| Account | Debit | Credit |
|---|---|---|
| 5110 Salaries (100,000 − 3,333.33) | 96,666.67 | |
| 5120 Allowances | 10,000 | |
| 1410 Employee loans | | 5,000 |
| 1420 Salary advances | | 10,000 |
| 4910 Payroll deductions kept | | 500 |
| 2130 Salaries payable | | 91,166.67 |

**Salary paid:** Dr 2130 Salaries payable 91,166.67; Cr Bank 91,166.67 (a BPV).

**Deductions larger than the salary:** pay is 0 and the shortfall is carried to the next month. Nothing is booked for the shortfall: only the part actually recovered is posted.

**Loan written off:** Dr 5140 Employee loans written off; Cr 1410.

## 5. Year end

Income 3,000,000 and expenses 2,200,000: every income account is debited and every expense account credited with its balance, and 3300 Retained earnings is credited with the profit of 800,000. The entry has its own type (CLOSING), so profit and loss reports leave it out and still show the closed year. It can be reversed.
