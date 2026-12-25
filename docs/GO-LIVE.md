# Going live: converting the old finance data

For the person who does the conversion, together with the accountant. Rehearse on a copy first. The figures you enter in the rehearsal are saved in a file and used again on the real day.

Commands below use `trade_prod` for the live database and `trade_rehearsal` for a copy. Use your own names.

## What the conversion does

`php artisan finance:convert` copies the old cash book into double-entry:

| Old record | Becomes |
|---|---|
| Account opening balance | Opening voucher `OLD-OB-…` |
| Expense, supplier payment, salary payment | Payment voucher `OLD-…` |
| Transfer | Contra voucher `OLD-…` |
| Customer payment | Receipt voucher `OLD-…` that settles its invoice |
| Invoice | The same invoice with the same number, now posted |
| Purchase order | Not posted: an order is not a debt. The unpaid part is listed |
| Voided record | Cancelled voucher |

Dates stay as they were. The old tables are not changed, except that converted invoices get their new status (the old one is kept beside it). Without `--commit` nothing is saved. It can be run again safely: what is already converted is left alone.

Every run writes three files to `storage/app/private/conversion/<date and time>/`:

- `questions.csv`: what only you can answer.
- `please-check.csv`: converted, but worth looking at.
- `before-and-after.csv`: every cash, bank and customer balance, with the reason for each difference.

## 1. Back up, and test the backup

```bash
mysqldump --single-transaction --routines --triggers trade_prod > before-conversion.sql
```

A backup is only good if it can be restored. Restore it into the rehearsal database:

```bash
mysql -e "CREATE DATABASE trade_rehearsal"
```

```bash
mysql trade_rehearsal < before-conversion.sql
```

Check that both databases have the same number of rows in `transactions`, `customer_invoices` and `customer_payments`. Also copy the `storage/app` folder and the `.env` file. Keep all copies outside the server.

## 2. Rehearse on the copy

Point a test installation's `.env` at `trade_rehearsal`, and check it before every step:

```bash
php artisan tinker --execute="echo DB::connection()->getDatabaseName();"
```

The app now asks the database for the isolation level `READ COMMITTED`, so that balance checks see the latest figures. This needs the binary log format `ROW` or `MIXED` (the usual defaults), or no binary log. Check that the answer isn't `STATEMENT`:

```bash
php artisan tinker --execute="echo DB::selectOne('SELECT @@binlog_format AS f')->f;"
```

Update the database and add the new permissions, chart of accounts and HR lists. These only add; they don't overwrite:

```bash
php artisan migrate --force
```

```bash
php artisan db:seed --class=RolesAndPermissionsSeeder --force
```

```bash
php artisan db:seed --class=ChartOfAccountsSeeder --force
```

```bash
php artisan db:seed --class=HrSetupSeeder --force
```

Before converting, check two things. Neither can be changed after the conversion is saved:

- Accounting → Accounting Settings: the month in which the financial year starts. It is set to July.
- Accounting → Cash & Bank Accounts: every bank account has the type Bank and the right currency.

Try the conversion:

```bash
php artisan finance:convert
```

Open `questions.csv`, fill in the last column and save it as CSV. For example: `USD 280.50` for an invoice's currency and rate, `advance` for a payment without an invoice, or `skip` to leave a record out. Run it with your answers:

```bash
php artisan finance:convert --answers=questions.csv
```

An answer can lead to a new question. The new `questions.csv` also contains the answers you already gave, so always continue with the newest file. When the command says "Ready", save it:

```bash
php artisan finance:convert --answers=questions.csv --commit
```

It saves only if no question is open, the trial balance balances, the control accounts agree with their ledgers and every difference is explained.

## 3. Compare and sign off

With the accountant, check:

- [ ] `docs/CHART_OF_ACCOUNTS.md`, `docs/POSTING_MAP.md` and the decisions marked "Yes" in `docs/DECISIONS.md`.
- [ ] Every line of `before-and-after.csv`. A difference must be a reason you accept.
- [ ] Every line of `please-check.csv`.
- [ ] Bank balances against bank statements, and cash against a cash count.
- [ ] Unpaid invoices against what customers really owe.
- [ ] Opening balance equity (3900): the accountant moves it to capital or retained earnings with a journal voucher.
- [ ] Trial balance, profit and loss, and balance sheet.

Name of accountant, date and signature: ______________________

Keep the answered `questions.csv`.

## 4. The real day

1. Tell everyone to stop using the system: `php artisan down`.
2. Take a new backup (step 1) and restore it once more to be sure.
3. Install the new code: `composer install --no-dev --optimize-autoloader`, `npm run build`, then `php artisan optimize:clear`.
4. Check the database name, then run the migration and the three seeders from step 2.
5. Run `finance:convert --answers=…` with the rehearsal's file. New records since the rehearsal may add questions.
6. Run it with `--commit`.
7. Compare `before-and-after.csv` with the signed one.
8. Give users their new permissions (Administration → Roles & Permissions). If only one person does finance, turn off the second approver in Accounting → Accounting Settings.
9. Enter what the old books never had: running employee loans (as opening loans) and unpaid supplier bills.
10. `php artisan up`.

## 5. Lock the old periods

When the figures are signed off, open Accounting → Financial Years, and lock every month up to the last finished one. After that nothing can be posted into them. Each month asks for a cash count. For an old month that was never counted, enter the balance from the books and write that in the note. If the books show less than zero for that month, enter 0 and write the reason in the note. A month with a draft in it can't be locked: `please-check.csv` lists the old draft invoices, so issue or cancel them first. Only Admin can reopen a month, and must give a reason.

## 6. Going back

**Before anyone has worked in the new system:** restore the backup and the old code.

```bash
php artisan down
```

```bash
mysql -e "DROP DATABASE trade_prod; CREATE DATABASE trade_prod"
```

```bash
mysql trade_prod < before-conversion.sql
```

Dropping the database deletes everything entered since the backup. Take another backup first, whatever its state, and check the restore of `before-conversion.sql` worked in step 1.

**After people have worked in it:** don't restore, because that work would be lost. Correct single mistakes with a reversal; the old records are still there to compare with.
