<?php

namespace App\Services\Conversion;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\PurchaseOrder;
use App\Models\SalaryRun;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\DocumentBalances;
use App\Services\Accounting\DocumentWorkflow;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\SettlementService;
use App\Services\Accounting\VoucherService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Copies the old cash book into double-entry, once (docs/GO-LIVE.md). Every old transaction becomes one voucher with
 * the same date and a link back (legacy_ref); invoices keep their row and number. Old records are not changed, apart
 * from invoices, whose old status and amounts are kept in old_* columns. Whatever is not certain becomes a question.
 */
class LegacyConverter
{
    private const RATE = '(?<rate>\d{1,9}(\.\d{1,6})?)';

    private const NUMBER = '\d{1,13}(\.\d{1,2})?';

    private ConversionLog $log;

    private string $today;

    private string $openingDate;

    /** @var array<int, CustomerInvoice|string|null> by payment id: the invoice, 'advance', or null when unresolved */
    private array $matches = [];

    /** @var array<int, list<array{payment: CustomerPayment, amount: string}>> money received before the invoice date, by invoice id */
    private array $applyLater = [];

    public function __construct(
        private readonly AccountingSettings $settings, private readonly ChartOfAccountsService $chart, private readonly FiscalCalendarService $calendar,
        private readonly PostingService $posting, private readonly DocumentWorkflow $workflow, private readonly VoucherService $vouchers,
        private readonly SettlementService $settlements, private readonly DocumentBalances $documents, private readonly BalanceService $balances,
    ) {}

    public function convert(ConversionLog $log): void
    {
        $this->log = $log;
        $this->today = $this->settings->today();
        $this->matches = $this->applyLater = [];
        if (! $this->chart->isReady()) {
            throw new AccountingException('The chart of accounts is not set up yet. Run: php artisan db:seed --class=ChartOfAccountsSeeder');
        }
        $this->chart->seed();
        $this->posting->converting(function () {
            $transactions = Transaction::query()->with(['expense.expenseHead', 'expense.purchaseOrder' => fn ($q) => $q->withTrashed(), 'customerPayment.customer', 'salaryRun.lines', 'debitAccount', 'creditAccount'])->get();
            $invoices = CustomerInvoice::query()->with('customer')->get()->keyBy('id');
            $first = collect([$transactions->min(fn ($t) => $t->transaction_date->toDateString()), $invoices->whereNull('doc_status')->min(fn ($i) => $i->invoice_date->toDateString()), $this->existingOpening(), $this->today])->filter()->min();
            $this->openingDate = $this->existingOpening() ?? $this->calendar->ensureYearFor($first)->start_date->toDateString();

            Account::query()->orderBy('id')->get()->each(fn ($a) => $this->attempt("account:{$a->id}", $a->account_name, fn () => $this->opening($a)));
            Customer::query()->withTrashed()->where('opening_balance', '<>', 0)->get()->each(fn ($c) => $this->attempt("customer:{$c->id}", $c->customer_name, fn () => $this->customerOpening($c)));
            $this->matchPayments($transactions, $invoices);

            $events = [];
            foreach ($invoices->whereNull('doc_status') as $i) {
                $this->attempt("invoice:{$i->id}", "Invoice {$i->invoice_number}", function () use (&$events, $i) {
                    $events[] = [$this->date("invoice:{$i->id}", "Invoice {$i->invoice_number}", $i->invoice_date->toDateString(), $i->created_at), 0, $i->id, $i];
                });
            }
            foreach ($transactions as $t) {
                $this->attempt("transaction:{$t->id}", $this->label($t), function () use (&$events, $t) {
                    $events[] = [$t->isVoided() ? $t->transaction_date->toDateString() : $this->date("transaction:{$t->id}", $this->label($t), $t->transaction_date->toDateString(), $t->created_at), 1, $t->id, $t];
                });
            }
            sort($events); // by date, invoices first, then in the order they were entered
            foreach ($events as [$date, $kind, $id, $record]) {
                $kind === 0
                    ? $this->attempt("invoice:{$id}", "Invoice {$record->invoice_number}", fn () => $this->invoice($record, $date))
                    : $this->attempt("transaction:{$id}", $this->label($record), fn () => $this->transaction($record, $date));
            }
        });
        $this->checks();
    }

    /** Convert one record completely or not at all. */
    private function attempt(string $key, string $record, callable $do): void
    {
        try {
            DB::transaction($do);
        } catch (Unresolved $e) {
            $this->log->left[$key] = $e->getMessage();
        } catch (AccountingException $e) {
            try {
                $this->log->ask("{$key}:problem", $record, 'This can\'t be converted: '.$e->getMessage().' Correct it in the old data, or leave it out and enter it by hand afterwards.', []);
            } catch (Unresolved) {
                $this->log->left[$key] = $e->getMessage();
            }
        }
    }

    private function date(string $key, string $record, string $date, ?CarbonInterface $entered): string
    {
        $year = $entered?->copy()->subYear()->toDateString();
        if ($year && $date < $year) {
            // One mistyped year would move every opening balance.
            return $this->log->ask("{$key}:date", $record, "It is dated {$date}, but was entered on {$entered->toDateString()}, more than a year later. What is the right date?", [
                $date => fn ($a) => $this->isDate($a) ? $a : null,
            ], 'Repeat the date if it is right.');
        }
        if ($date > $this->today) {
            $date = $this->log->ask("{$key}:date", $record, "It is dated {$date}, in the future. What is the right date?", [
                $this->today => fn ($a) => $this->isDate($a) ? $a : null,
            ]);
        }

        return $date;
    }

    private function isDate(string $text): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $text <= $this->today;
    }

    // ─── Opening balances ──────────────────────────────────────────────────────

    private function existingOpening(): ?string
    {
        return Voucher::query()->where('type', 'OB')->where('legacy_ref', 'like', 'account:%')->min('voucher_date');
    }

    private function opening(Account $account): void
    {
        $amount = Money::of($account->opening_balance);
        if (Money::isZero($amount) || $this->isDone("account:{$account->id}")) {
            return;
        }
        $rate = $this->isBase($account->currency) ? '1' : $this->rate("account:{$account->id}:rate", $account->account_name, "The opening balance is {$account->currency} ".Money::format($amount).'. What was the exchange rate?');
        $side = Money::isNegative($amount) ? 'credit' : 'debit';
        $voucher = $this->vouchers->save(['type' => 'OB', 'voucher_date' => $this->openingDate, 'number' => "OLD-OB-{$account->id}", 'narration' => "Opening balance of {$account->account_name}",
            'lines' => [['ledger_account_id' => $account->ledger_account_id, $side => ltrim($amount, '-'), 'exchange_rate' => $rate]]]);
        $this->post($voucher, "account:{$account->id}");
        $this->log->count('Opening balances');
    }

    /** The typed opening balance of a customer never counted anywhere, so only the owner knows whether it is real. */
    private function customerOpening(Customer $customer): void
    {
        $number = "OLD-OPEN-{$customer->id}";
        if (CustomerInvoice::query()->withTrashed()->where('invoice_number', $number)->exists()) {
            return;
        }
        $amount = Money::of($customer->opening_balance);
        $answer = $this->log->ask("customer:{$customer->id}:opening", $customer->customer_name, 'The customer has a typed opening balance of '.Money::format($amount).', which the old books never used. Does the customer owe it?', ['ignore' => '/^(?<ignore>ignore)$/i'] + (Money::isPositive($amount) ? $this->termOptions() : []));
        if (! empty($answer['ignore'])) {
            return;
        }
        [$currency, $rate] = $this->terms($answer);
        $invoice = CustomerInvoice::create(['invoice_number' => $number, 'customer_id' => $customer->id, 'invoice_date' => $this->openingDate, 'due_date' => $this->openingDate, 'currency_code' => $currency, 'exchange_rate' => $rate,
            'subtotal' => $amount, 'total_amount' => $amount, 'base_total' => Money::mul($amount, $rate), 'amount_due' => $amount, 'status' => 'Draft', 'doc_status' => 'Draft', 'is_opening' => true, 'remarks' => 'Opening balance from the old books']);
        $this->postDocument($invoice);
        $this->log->count('Customer opening balances');
    }

    // ─── Invoices and receipts ─────────────────────────────────────────────────

    /** Which invoice each old payment belongs to: its link, else exactly the same number and customer. */
    private function matchPayments(Collection $transactions, Collection $invoices): void
    {
        foreach ($transactions->sortBy('id') as $t) {
            $p = $t->customerPayment;
            if (! $p || $t->isVoided() || $this->isDone("transaction:{$t->id}")) {
                continue;
            }
            $this->attempt("transaction:{$t->id}", $this->label($t), function () use ($p, $t, $invoices) {
                $reference = trim((string) $p->invoice_reference);
                $same = fn ($i) => $i->customer_id === $p->customer_id;
                $usable = fn ($i) => $i && $same($i) && $i->status !== 'Cancelled' && ! ($i->doc_status && $i->isEnded());
                $invoice = $p->customer_invoice_id ? $invoices->get($p->customer_invoice_id) : $invoices->first(fn ($i) => $same($i) && $i->invoice_number === $reference);
                if ($usable($invoice)) {
                    return $this->matches[$p->id] = $invoice;
                }
                $other = $reference === '' ? null : CustomerInvoice::query()->withTrashed()->where('invoice_number', $reference)->first();
                $hint = match (true) {
                    ! $other => '', $other->trashed() => 'That invoice was deleted.', $other->customer_id !== $p->customer_id => 'That invoice belongs to another customer.', default => 'That invoice is cancelled.'
                };
                $open = $invoices->filter($usable)->pluck('invoice_number')->take(8)->implode(', ');
                $this->matches[$p->id] = $this->log->ask("transaction:{$t->id}:invoice", $this->label($t), ($reference === '' ? 'It names no invoice.' : "It names invoice \"{$reference}\", which can't be used.").' Which invoice did it pay, or was it an advance?', [
                    'an invoice number' => fn ($a) => $invoices->first(fn ($i) => $usable($i) && strcasecmp($i->invoice_number, $a) === 0),
                    'advance' => fn ($a) => strtolower($a) === 'advance' ? 'advance' : null,
                ], trim($hint.($open ? " Invoices of this customer: {$open}." : '')));
            });
        }
    }

    /** @return Collection<int, CustomerPayment> the payments that belong to an invoice, oldest first */
    private function paymentsOf(CustomerInvoice $invoice): Collection
    {
        $ids = array_keys(array_filter($this->matches, fn ($m) => $m instanceof CustomerInvoice && $m->id === $invoice->id));

        return CustomerPayment::query()->with('transaction')->findMany($ids)->sortBy(fn ($p) => [$p->transaction->transaction_date->toDateString(), $p->transaction_id])->values();
    }

    /** @return array{0: string, 1: string} currency and rate, which the old invoices never stored */
    private function invoiceTerms(CustomerInvoice $invoice): array
    {
        if ($invoice->doc_status !== null) {
            return [$invoice->currency_code, $invoice->exchange_rate];
        }
        $payments = $this->paymentsOf($invoice);
        $currencies = $payments->pluck('foreign_currency')->unique()->values();
        if ($currencies->count() === 1 && $this->isBase($currencies[0])) {
            return [$this->settings->baseCurrency(), '1'];
        }
        $hint = $currencies->isNotEmpty()
            ? 'Paid in '.$currencies->implode(' and ').' at '.$payments->pluck('exchange_rate')->unique()->map(fn ($r) => (float) $r)->implode(', ').'. The rate on the invoice date may have been different.'
            : ($invoice->customer?->currency ? "The customer's usual currency is {$invoice->customer->currency->currency_code}." : '');

        return $this->terms($this->log->ask("invoice:{$invoice->id}:rate", "Invoice {$invoice->invoice_number}, {$invoice->customer?->customer_name}, ".$invoice->invoice_date->format('d M Y').', '.Money::format($invoice->total_amount), 'What was its currency, and the exchange rate on the invoice date?', $this->termOptions(), $hint));
    }

    private function invoice(CustomerInvoice $invoice, string $date): void
    {
        $old = ['old_status' => $invoice->status, 'old_amount_paid' => $invoice->amount_paid, 'old_amount_due' => $invoice->amount_due];
        $label = "Invoice {$invoice->invoice_number}";
        $payments = $this->paymentsOf($invoice);
        if ($invoice->status === 'Cancelled') {
            $invoice->forceFill($old + ['doc_status' => 'Cancelled', 'status_reason' => 'Cancelled in the old books'])->save();
            $this->log->count('Cancelled invoices');

            return;
        }
        if ($invoice->status === 'Draft' && $payments->isEmpty()) {
            $invoice->forceFill($old + ['doc_status' => 'Draft', 'currency_code' => $invoice->customer?->currency?->currency_code])->save();
            $this->log->count('Draft invoices');
            $this->log->warn($label, 'It is still a draft, so nothing is owed on it. Issue or cancel it before you lock '.$invoice->invoice_date->format('F Y').'.');

            return;
        }
        [$currency, $rate] = $this->invoiceTerms($invoice);
        if (! Money::isPositive($invoice->total_amount)) {
            throw new AccountingException('its total is '.Money::format($invoice->total_amount).'.');
        }
        $invoice->forceFill($old + ['doc_status' => 'Draft', 'invoice_date' => $date, 'currency_code' => $currency, 'exchange_rate' => $rate, 'base_total' => Money::mul($invoice->total_amount, $rate)])->save();
        $this->postDocument($invoice);
        $this->log->count('Issued invoices');

        if ($old['old_status'] === 'Draft') {
            $this->log->warn($label, 'It was still a draft but had been paid, so it was converted as issued.');
        }
        if ($old['old_status'] === 'Paid' && $payments->isEmpty()) {
            $this->log->warn($label, 'It was marked Paid without any payment. It is converted as unpaid. If the money was received, record the receipt.');
        }
        foreach ($this->applyLater[$invoice->id] ?? [] as ['payment' => $p, 'amount' => $amount]) {
            $use = Money::min($amount, $this->documents->outstanding($invoice->refresh())[0]);
            if (! Money::isPositive($use)) {
                $this->log->warn($this->label($p->transaction), "{$invoice->invoice_number} was already paid in full, so this stays an advance of the customer.");

                continue;
            }
            $settlement = $this->settlements->create(['party_type' => 'customer', 'party_id' => $invoice->customer_id, 'kind' => 'apply_advance', 'settle_date' => $date, 'currency' => $currency, 'allocations' => [$invoice->id => $use],
                'remarks' => "Payment received before {$invoice->invoice_number} was issued", 'voucher' => ['number' => "OLD-{$p->transaction_id}-USE"]]);
            $this->post($settlement->voucher, "transaction:{$p->transaction_id}:use");
        }
        $due = $this->documents->outstanding($invoice->refresh())[0];
        if (isset($this->applyLater[$invoice->id]) && Money::isPositive($due) && $payments->every(fn ($p) => $p->transaction->transaction_date->toDateString() < $date)) {
            $this->log->warn($label, "{$currency} ".Money::format($due).' is still open after its payments. If it was accepted as a deduction, enter a credit note.');
        }
    }

    private function receipt(Transaction $t, CustomerPayment $p, string $date): void
    {
        $key = "transaction:{$t->id}";
        $match = $this->matches[$p->id] ?? throw new Unresolved($this->log->left[$key] ?? 'waiting for an answer');
        $invoice = $match === 'advance' ? null : CustomerInvoice::query()->findOrFail($match->id);
        $account = $t->debitAccount;
        $currency = $p->foreign_currency;
        $received = Money::of($p->received_fc);
        $net = Money::sub($received, $p->wh_tax_amount_fc);
        $charges = Money::of($p->remittance_charges);
        [$bank, $gap] = [$t->amount, '0.00'];

        if ($invoice) {
            try {
                [$invoiceCurrency] = $this->invoiceTerms($invoice);
            } catch (Unresolved $e) {
                $invoiceCurrency = $e->skipped ? null : throw $e;
            }
            $why = match (true) {
                $invoiceCurrency === null => "{$invoice->invoice_number} is left out.",
                $invoiceCurrency !== $currency => "It was received in {$currency}, but {$invoice->invoice_number} is in {$invoiceCurrency}.",
                $invoice->doc_status === null && $invoice->invoice_date->toDateString() <= $date => "{$invoice->invoice_number} is not converted.",
                default => null,
            };
            if ($why) {
                $this->log->ask("{$key}:unmatched", $this->label($t), "{$why} Record it as an advance of the customer?", ['advance' => '/^advance$/i']);
                $invoice = null;
            }
        }
        if (! $this->isBase($account->currency)) {
            // The old books added the PKR amount to a foreign account at face value.
            $arrived = $this->log->ask("{$key}:received", $this->label($t), 'The old books added PKR '.Money::format($t->amount)." to {$account->account_name}, a {$account->currency} account. How many {$account->currency} arrived?", [$net => '/^(?<amount>'.self::NUMBER.')$/'], "{$currency} ".Money::format($net).' was due after tax.');
            $bank = Money::of($arrived['amount']);
            $charges = $account->currency === $currency ? Money::sub($net, $bank) : '0.00';
            if (Money::isNegative($charges)) {
                throw new AccountingException("more {$account->currency} arrived than was received.");
            }
        }

        $allocations = [];
        $early = $invoice && $date < $invoice->documentDate();
        if ($invoice && ! $early) {
            $due = $this->documents->outstanding($invoice)[0];
            $take = Money::min($received, $due);
            $short = Money::sub($due, $take);
            if (Money::isPositive($short) && $this->paymentsOf($invoice)->last()->id === $p->id) {
                $answer = $this->log->ask("invoice:{$invoice->id}:short", "Invoice {$invoice->invoice_number}", "{$currency} ".Money::format(Money::sub($invoice->total_amount, $short)).' of '.Money::format($invoice->total_amount).' was paid. Is the rest ('.Money::format($short).') still owed, or was it accepted as a deduction?', ['open' => '/^(open)$/i', 'deduction' => '/^(deduction)$/i']);
                $gap = strtolower($answer[1]) === 'deduction' ? $short : '0.00';
            }
            $allocations[$invoice->id] = Money::add($take, $gap);
            if (Money::cmp($received, $take) > 0) {
                $this->log->warn($this->label($t), "{$currency} ".Money::format(Money::sub($received, $take))." more than was owed on {$invoice->invoice_number}: recorded as an advance of the customer.");
            }
        }
        $settlement = $this->settlements->create([
            'party_type' => 'customer', 'party_id' => $p->customer_id, 'kind' => 'money', 'settle_date' => $date, 'account_id' => $account->id, 'currency' => $currency, 'exchange_rate' => $p->exchange_rate,
            'amount' => $net, 'withholding_tax' => $p->wh_tax_amount_fc, 'deduction' => $gap, 'bank_charges' => $charges, 'bank_amount' => $bank, 'allocations' => $allocations,
            'remarks' => mb_substr((string) $t->remarks, 0, 1000) ?: null, 'exact_bank_amount' => true, 'voucher' => ['number' => "OLD-{$t->id}"],
        ]);
        $settlement->update(['created_by' => $t->created_by]);
        $this->post($settlement->voucher, $key, $t);
        if ($early) {
            $this->applyLater[$invoice->id][] = ['payment' => $p, 'amount' => $received]; // only once the money is really in the books
        }
        $this->log->count('Customer payments');
    }

    // ─── Other transactions ────────────────────────────────────────────────────

    private function transaction(Transaction $t, string $date): void
    {
        $key = "transaction:{$t->id}";
        if ($this->isDone($key)) {
            return;
        }
        $amount = Money::of($t->amount);
        if ($p = $t->customerPayment) {
            if (Money::cmp($p->actual_pkr_received, $amount) !== 0 || $p->account_id !== $t->debit_account_id) {
                $this->log->warn($this->label($t), 'The payment and its transaction don\'t agree (amount or account). The transaction was used, because the balances came from it.');
            }
            if (! $t->isVoided()) {
                $this->receipt($t, $p, $date);

                return;
            }
        }
        if (Money::isZero($amount)) {
            $this->log->warn($this->label($t), 'The amount is zero, so there was nothing to convert.');

            return;
        }
        if ($t->transaction_type === 'JournalEntry') {
            $this->transfer($t, $date, $amount);

            return;
        }

        $account = $t->debitAccount;
        $text = trim((string) ($t->expense?->description ?: $t->remarks));
        $party = [];
        if ($t->expense) {
            $ledger = LedgerAccount::query()->find($t->expense->expenseHead?->ledger_account_id) ?? throw new AccountingException('its expense head has no account.');
            $po = $t->expense->purchaseOrder;
            $text = trim(($po ? "{$po->po_number}: " : '').$text);
            $party = $po?->supplier_id ? ['party_type' => 'supplier', 'party_id' => $po->supplier_id] : [];
        } elseif ($t->salaryRun) {
            $ledger = $this->settings->account('salaries_expense');
            $text = "Salaries {$t->salaryRun->month}, old salary sheet";
            if (Money::isNegative($amount)) {
                $this->log->warn($this->label($t), 'The old salary total was negative and increased the money in the account. It is copied as it was: check it.');
            }
        } elseif ($p) {
            $ledger = $this->settings->account('receivables');
            $party = ['party_type' => 'customer', 'party_id' => $p->customer_id];
        } else {
            $ledger = $this->log->ask("{$key}:account", $this->label($t), 'Nothing explains this transaction: its expense, payment or salary is missing. Which account does it belong to?', [
                'an account code, e.g. '.(LedgerAccount::query()->where('name', 'Miscellaneous')->value('code') ?? '5308') => fn ($a) => LedgerAccount::query()->manual()->where('code', $a)->first(),
            ], $text);
        }
        // Money goes out, except for a receipt; a negative amount turns that around.
        $out = ($t->transaction_type !== 'CustomerReceipt') !== Money::isNegative($amount);
        [$paid, $rate] = $this->isBase($account->currency) || $t->isVoided() ? [ltrim($amount, '-'), '1'] : $this->foreignMoney($t, $account);
        $voucher = $this->vouchers->save(['type' => Voucher::typeFor($account, $out), 'number' => "OLD-{$t->id}", 'voucher_date' => $date, 'account_id' => $account->id, 'exchange_rate' => $rate, 'narration' => mb_substr($text, 0, 1000) ?: null,
            'lines' => [['ledger_account_id' => $ledger->id, 'amount' => $paid, 'description' => mb_substr($text, 0, 500) ?: null] + $party]]);
        $t->isVoided() ? $this->cancel($voucher, $t) : $this->post($voucher, $key, $t, $t->salaryRun ? 'old_salary' : 'general');
        $this->log->count($t->isVoided() ? 'Voided records, kept as cancelled' : ($t->expense ? 'Expenses' : ($t->salaryRun ? 'Salary payments' : 'Other transactions')));
    }

    private function transfer(Transaction $t, string $date, string $amount): void
    {
        [$from, $to] = [$t->creditAccount, $t->debitAccount];
        if ($from->id === $to->id) {
            throw new AccountingException('it moves money from an account to the same account.');
        }
        $in = $amount;
        $rate = '1';
        if (! $t->isVoided() && ! ($this->isBase($from->currency) && $this->isBase($to->currency))) {
            $foreign = ! $this->isBase($from->currency) && ! $this->isBase($to->currency);
            if ($from->currency === $to->currency) {
                [$amount, $rate] = $this->foreignMoney($t, $from);
                $in = $amount;
            } else {
                $answer = $this->log->ask("transaction:{$t->id}:amounts", $this->label($t), "It moved the same number from a {$from->currency} account to a {$to->currency} account. How much {$from->currency} left, and how much {$to->currency} arrived?".($foreign ? " Add the {$from->currency} rate to PKR." : ''), [
                    $amount.' 28000.00'.($foreign ? ' 280' : '') => '/^(?<out>'.self::NUMBER.')\s+(?<in>'.self::NUMBER.')'.($foreign ? '\s+'.self::RATE : '').'$/',
                ]);
                [$amount, $in, $rate] = [Money::of($answer['out']), Money::of($answer['in']), $answer['rate'] ?? '1'];
            }
        }
        $voucher = $this->vouchers->save(['type' => 'CONTRA', 'number' => "OLD-{$t->id}", 'voucher_date' => $date, 'account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $amount, 'to_amount' => $in, 'exchange_rate' => $rate, 'narration' => mb_substr((string) $t->remarks, 0, 1000) ?: null]);
        $t->isVoided() ? $this->cancel($voucher, $t) : $this->post($voucher, "transaction:{$t->id}", $t);
        $this->log->count($t->isVoided() ? 'Voided records, kept as cancelled' : 'Transfers');
    }

    // ─── Helpers ───────────────────────────────────────────────────────────────

    private function post(Voucher $voucher, string $ref, ?Transaction $from = null, ?string $purpose = null): void
    {
        $this->calendar->ensureYearFor($voucher->voucher_date->toDateString());
        $voucher->fill(['legacy_ref' => $ref, 'created_by' => $from?->created_by] + ($purpose ? ['purpose' => $purpose] : []))->save();
        $voucher->update(['doc_status' => 'Approved', 'status_reason' => 'Converted from the old books']);
        $this->workflow->post($voucher);
    }

    private function postDocument(CustomerInvoice $invoice): void
    {
        $this->calendar->ensureYearFor($invoice->documentDate());
        $invoice->update(['doc_status' => 'Approved', 'status_reason' => 'Converted from the old books']);
        $this->workflow->post($invoice);
    }

    /** A voided record never counted: it is kept as a voucher that was cancelled. */
    private function cancel(Voucher $voucher, Transaction $t): void
    {
        $voucher->fill(['legacy_ref' => "transaction:{$t->id}", 'created_by' => $t->created_by] + ($t->salaryRun ? ['purpose' => 'old_salary'] : []))->save();
        $voucher->update(['doc_status' => 'Cancelled', 'cancelled_by' => $t->voided_by, 'cancelled_at' => $t->voided_at, 'status_reason' => mb_substr('Voided in the old books: '.$t->void_reason, 0, 500)]);
    }

    private function isDone(string $ref): bool
    {
        return Voucher::query()->where('legacy_ref', $ref)->exists();
    }

    private function isBase(string $currency): bool
    {
        return $currency === $this->settings->baseCurrency();
    }

    private function rate(string $key, string $record, string $question): string
    {
        return $this->log->ask($key, $record, $question, ['280.50' => '/^'.self::RATE.'$/'])['rate'];
    }

    /** The old screens printed "PKR" beside every amount, so a number taken from a foreign account may be either currency. @return array{0: string, 1: string} amount and rate */
    private function foreignMoney(Transaction $t, Account $account): array
    {
        $number = ltrim(Money::of($t->amount), '-');
        $answer = $this->log->ask("transaction:{$t->id}:money", $this->label($t), 'The old books took '.Money::format($number)." out of {$account->account_name}, a {$account->currency} account. How many {$account->currency} was it, and at what exchange rate?",
            ["{$number} 280.50" => '/^(?<amount>'.self::NUMBER.')\s+'.self::RATE.'$/'], "If the {$number} were rupees, enter the {$account->currency} that really left the bank.");

        return [Money::of($answer['amount']), $answer['rate']];
    }

    private function termOptions(): array
    {
        $base = $this->settings->baseCurrency();

        return [$base => "/^(?<currency>{$base})$/i", 'USD 280.50' => fn ($a) => preg_match('/^(?<currency>[A-Z]{3})\s+'.self::RATE.'$/i', $a, $m) && strtoupper($m['currency']) !== $base && (float) $m['rate'] > 0 ? $m : null];
    }

    private function terms(array $answer): array
    {
        return [strtoupper($answer['currency']), $answer['rate'] ?? '1'];
    }

    private function label(Transaction $t): string
    {
        $what = match (true) {
            $t->customerPayment !== null => "Payment {$t->customerPayment->id} of {$t->customerPayment->customer?->customer_name}", $t->expense !== null => "Expense {$t->expense->id}",
            $t->salaryRun !== null => "Salary {$t->salaryRun->month}", $t->transaction_type === 'JournalEntry' => 'Transfer', default => $t->transaction_type,
        };

        return "{$what}, transaction {$t->id}, ".$t->transaction_date->format('d M Y').', '.Money::format($t->amount);
    }

    /** Things the conversion can't fix but the owner should know. */
    private function checks(): void
    {
        foreach (Account::query()->get() as $a) {
            [$lowest, $on] = $this->balances->lowestFrom($a, $this->openingDate);
            if (Money::isNegative($lowest)) {
                $this->log->warn($a->account_name, "The balance went down to {$a->currency} ".Money::format($lowest).' on '.date('d M Y', strtotime($on)).'. The history is copied as it was; until this is corrected, nothing more can be paid from this account on or before that date.');
            }
            if ($a->account_type === 'Cash' && ($a->bank_id || $a->account_number)) {
                $this->log->warn($a->account_name, 'It has a bank or an account number, but its type is Cash. If it is a bank account, change its type before converting.');
            }
        }
        foreach (PurchaseOrder::query()->get() as $po) {
            $left = $po->unbilled();
            if (Money::isPositive($left)) {
                $this->log->warn($po->po_number, 'PKR '.Money::format($left).' is not billed or paid. If it is owed, enter a supplier bill from this order.'.($po->supplier_id ? '' : ' The order has no supplier: choose one first.'));
            }
        }
        foreach (Employee::query()->where('salary', '>', 0)->whereColumn('salary', '<>', 'basic_salary')->get() as $e) {
            $this->log->warn($e->employee_name, 'The unused salary field ('.Money::format($e->salary).') differs from the basic salary ('.Money::format($e->basic_salary).'), which payroll uses. Check the employee\'s salary.');
        }
        foreach (SalaryRun::query()->with('lines.employee')->orderBy('month')->get() as $run) {
            if (! $run->isPaid()) {
                $this->log->warn("Salary {$run->month}", 'This old salary sheet was never paid. Make a payroll for the month instead.');
            }
            foreach ($run->lines->filter(fn ($l) => Money::isPositive($l->loan_balance) || Money::isPositive($l->loan_deduction) || Money::isPositive($l->advance)) as $l) {
                $this->log->warn("Salary {$run->month}, {$l->employee?->employee_name}", 'Loan balance '.Money::format($l->loan_balance).', loan deducted '.Money::format($l->loan_deduction).', advance '.Money::format($l->advance).'. The old books never recorded the loan itself. If money is still owed, enter it as an opening loan.');
            }
        }
    }
}
