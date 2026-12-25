<?php

namespace Tests\Support;

use App\Models\Account;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Settlement;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\JournalDraft;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use App\Services\Reports\PartyReports;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;

/** Double-entry fixtures (trade_test only). Call setUpAccounting() in setUp(). "Today" is 20 Nov 2026. */
trait BuildsAccounting
{
    protected User $admin;

    protected User $approver;

    protected function setUpAccounting(): void
    {
        Carbon::setTestNow('2026-11-20 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['PKR' => 'Pakistani Rupee', 'USD' => 'US Dollar', 'EUR' => 'Euro'] as $code => $name) {
            Currency::firstOrCreate(['currency_code' => $code], ['currency_name' => $name, 'symbol' => $code, 'status' => true, 'is_default' => $code === 'PKR']);
        }
        $this->seed(ChartOfAccountsSeeder::class);
        $this->admin = tap(User::factory()->create(['name' => 'Maker']))->assignRole('Admin');
        $this->approver = tap(User::factory()->create(['name' => 'Checker']))->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    protected function userWith(string ...$permissions): User
    {
        return tap(User::factory()->create())->givePermissionTo($permissions);
    }

    protected function secondApprover(bool $required): void
    {
        app(AccountingSettings::class)->set('require_second_approver', $required ? '1' : '0');
    }

    /** A cash/bank account, optionally holding money since 1 July 2026. */
    protected function moneyAccount(string $name = 'Main Cash', string $type = 'Cash', string $holds = '0', string $currency = 'PKR', string $rate = '1', string $overdraft = '0', string $since = '2026-07-01'): Account
    {
        $account = Account::create(['account_name' => $name, 'account_type' => $type, 'currency' => $currency, 'status' => true, 'overdraft_limit' => $overdraft])->refresh();
        if (! Money::isZero($holds)) {
            $extra = ['currency' => $currency, 'fc' => $holds, 'rate' => $rate];
            $pkr = Money::mul($holds, $rate);
            $this->postLines($since, [['debit', $account->ledgerAccount, $pkr, $extra], ['credit', $this->ledger('opening_balance_equity'), $pkr]], 'OB');
        }

        return $account;
    }

    protected function ledger(string $purposeOrCode): LedgerAccount
    {
        return is_numeric($purposeOrCode)
            ? LedgerAccount::query()->where('code', $purposeOrCode)->firstOrFail()
            : app(AccountingSettings::class)->account($purposeOrCode);
    }

    /** @param list<array{0: string, 1: LedgerAccount, 2: string, 3?: array}> $lines */
    protected function postLines(string $date, array $lines, string $type = 'TEST', ?string $key = null): JournalEntry
    {
        $draft = new JournalDraft($date, $type, $key ?? uniqid('test:', true), 'Test entry');
        foreach ($lines as $line) {
            $draft->line($line[0], $line[1], $line[2], $line[3] ?? []);
        }

        return app(PostingService::class)->post($draft);
    }

    protected function balanceOf(LedgerAccount|string $account, ?string $date = null): string
    {
        return app(BalanceService::class)->balance(is_string($account) ? $this->ledger($account) : $account, $date);
    }

    /** What must always be true of the books. */
    protected function assertBooksBalance(): void
    {
        $unbalanced = DB::table('journal_lines')->groupBy('journal_entry_id')->havingRaw('SUM(debit) <> SUM(credit)')->pluck('journal_entry_id');
        $this->assertCount(0, $unbalanced, 'every journal balances');
        $orphans = DB::table('journal_lines AS l')->join('ledger_accounts AS a', 'a.id', '=', 'l.ledger_account_id')
            ->whereNotNull('a.party_type')->where(fn ($q) => $q->whereNull('l.party_id')->orWhereColumn('l.party_type', '<>', 'a.party_type'))->count();
        $this->assertSame(0, $orphans, 'every control account line names its party');
    }

    /** Lines of an entry as "code D|C amount" (cash and bank accounts by name), for compact assertions. */
    protected function linesOf(JournalEntry $entry): array
    {
        return $entry->lines()->with('ledgerAccount.cashBankAccount')->get()
            ->map(fn ($l) => ($l->ledgerAccount->cashBankAccount->account_name ?? $l->ledgerAccount->code).' '.(Money::isPositive($l->debit) ? "D {$l->debit}" : "C {$l->credit}"))->all();
    }

    protected function customer(string $name = 'Acme', string $currency = 'USD'): Customer
    {
        return Customer::create(['customer_name' => $name, 'contact_person' => 'A', 'status' => true, 'currency_id' => Currency::where('currency_code', $currency)->value('id')]);
    }

    /** Browsers send every value as text. */
    protected function asForm(array $data): array
    {
        array_walk_recursive($data, fn (&$v) => $v = $v === null ? null : (string) $v);

        return $data;
    }

    /** Approve (as the second person) and post a document. */
    protected function postDocument(string $type, Model $document): JournalEntry
    {
        $this->actingAs($this->approver);
        $this->post(route('documents.action', [$type, $document->getKey(), 'approve-post']))->assertSessionMissing('error')->assertSessionHas('success');
        $this->actingAs($this->admin);

        return $document->refresh()->journalEntry;
    }

    protected function reverseDocument(string $type, Model $document, string $date, string $reason = 'Entered wrongly'): TestResponse
    {
        return $this->post(route('documents.action', [$type, $document->getKey(), 'reverse']), compact('date', 'reason'));
    }

    protected function draftInvoice(Customer $customer, string $amount = '1000', string $currency = 'USD', ?string $rate = '280', array $extra = []): CustomerInvoice
    {
        $this->post(route('customer-invoices.store'), $this->asForm($extra + ['customer_id' => $customer->id, 'currency_code' => $currency, 'exchange_rate' => $rate,
            'invoice_date' => '2026-10-01', 'due_date' => '2026-10-31', 'items' => [['amount' => $amount]]]))->assertSessionHasNoErrors();

        return CustomerInvoice::query()->latest('id')->firstOrFail();
    }

    protected function invoice(Customer $customer, string $amount = '1000', string $currency = 'USD', ?string $rate = '280', array $extra = []): CustomerInvoice
    {
        return tap($this->draftInvoice($customer, $amount, $currency, $rate, $extra), fn ($i) => $this->postDocument('customer-invoices', $i));
    }

    protected function draftSettlement(string $side, array $data): Settlement
    {
        $this->post(route($side === 'customer' ? 'receipts.store' : 'supplier-payments.store'), $this->asForm($data + ['kind' => 'money', 'settle_date' => '2026-11-10']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Settlement::query()->latest('id')->firstOrFail();
    }

    protected function settle(string $side, array $data): Settlement
    {
        return tap($this->draftSettlement($side, $data), fn ($s) => $this->postDocument('vouchers', $s->voucher));
    }

    /** Stored paid/due/status of every invoice and bill must equal what the settlements and journals say. */
    protected function assertStoredTotalsAgree(): void
    {
        foreach ([CustomerInvoice::class, SupplierBill::class] as $class) {
            foreach ($class::query()->whereNotNull('doc_status')->get() as $d) {
                $stored = [$d->amount_paid, $d->amount_due, $d->status];
                $d->syncStatus();
                $this->assertSame($stored, [$d->amount_paid, $d->amount_due, $d->status], $d->documentLabel());
            }
        }
        foreach (['customer', 'supplier'] as $side) {
            $this->assertTrue(app(PartyReports::class)->ageing($side, '2099-12-31')->agrees, "{$side} documents agree with the control account");
        }
    }
}
