# Payroll rules

How a salary is calculated. The code is `App\Services\Payroll\PayrollCalculator`; the entries are in `POSTING_MAP.md`.

## Steps each month

1. Enter attendance, or import the machine's file, att2000.mdb or attlog.dat (**Attendance → Import from machine**), approve leave requests, and record deductions for the month.
2. **Payroll → New payroll**: choose the month and the employees. Each line can be opened to see every amount, to type another value with a reason, or to add a deduction.
3. If attendance, salaries or loans change, press **Recalculate**. Typed values are kept.
4. Post it. If approval is switched on for payroll, a second person approves it first. This books the salaries as owed. If anything changed since the calculation, approving and posting are refused until it is recalculated.
5. **Pay salaries** on the same page makes a payment voucher for everyone, a department or one person, in full or in part.

## Calculation

| Step | Rule |
|---|---|
| Salary | The dated salary in force on the last day employed in the month |
| Part month | Basic and allowances × calendar days employed ÷ days in the month |
| Daily rate | Basic ÷ 30 (or calendar days, working days, another fixed number) |
| Hourly rate | Daily rate ÷ hours per day (8) |
| Unpaid absence and leave | Days × daily rate, at most the basic. Away on every working day: the whole basic |
| Late | Late minutes × hourly rate ÷ 60, or one day for every 3 lates, or nothing. Up to 15 minutes isn't late; after that the full lateness counts |
| Overtime | Only if switched on: hours × hourly rate × the overtime rate |
| Deductions for broken rules | Recorded under HR → Deductions, a fixed amount or days × daily rate. Each is taken once, by the first payroll whose month has reached its date |
| Advances and loans | What the schedule says is due by this month and wasn't recovered yet, never more than the balance |
| Net pay | Never below 0. Other deductions that didn't fit are carried to the next month |

The rules are set in **HR → Payroll rules** for the company, and can differ for a department or an employee. The most specific one wins.

## Example

Basic 60,000, allowances 6,000, 2 absent days, 90 late minutes, loan instalment 5,000. Daily rate 2,000, hourly rate 250.

66,000 − 4,000 (absence) − 375 (late) − 5,000 (loan) = **56,625**.

## Not included

Income tax, EOBI, provident fund and gratuity. Each could be added as a kind of `payroll_components` with its own account in the accounting settings.
