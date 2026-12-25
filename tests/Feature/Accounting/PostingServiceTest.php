<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Customer;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

/** The rules every journal must pass (docs/FINANCE_RULES.md §2). Fault numbers refer to docs/DECISIONS.md. */
class PostingServiceTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
    }

    private function refuses(string $message, callable $do): void
    {
        $before = JournalEntry::count();
        try {
            $do();
            $this->fail("Expected a refusal: {$message}");
        } catch (AccountingException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($before, JournalEntry::count(), 'a refused posting leaves nothing behind');
    }

    public function test_a_balanced_entry_is_posted_with_a_number_and_period(): void
    {
        $cash = $this->moneyAccount(holds: '1000');
        $entry = $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '400.50'], ['credit', $cash->ledgerAccount, '400.50']]);

        $this->assertMatchesRegularExpression('/^JE-2026-\d{5}$/', $entry->number);
        $this->assertSame('Nov 2026', $entry->period->name);
        $this->assertSame('599.50', $this->balanceOf($cash->ledgerAccount));
        $this->assertSame('400.50', $this->balanceOf('5301'));
        $this->assertBooksBalance();
    }

    public function test_debits_must_equal_credits(): void
    {
        $this->refuses('don\'t agree', fn () => $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '100'], ['credit', $this->ledger('3100'), '99.99']]));
        $this->refuses('at least two lines', fn () => $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '0'], ['credit', $this->ledger('3100'), '0']]));
    }

    public function test_groups_inactive_accounts_and_missing_parties_are_refused(): void
    {
        $capital = $this->ledger('3100');
        $this->refuses('is a group', fn () => $this->postLines('2026-11-10', [['debit', $this->ledger('5300'), '1'], ['credit', $capital, '1']]));
        $this->refuses('needs a customer', fn () => $this->postLines('2026-11-10', [['debit', $this->ledger('receivables'), '1'], ['credit', $capital, '1']]));

        // Fault 6: an inactive account accepted expenses.
        $cash = $this->moneyAccount();
        $cash->update(['status' => false]);
        $this->refuses('is inactive', fn () => $this->postLines('2026-11-10', [['debit', $cash->ledgerAccount->fresh(), '1'], ['credit', $capital, '1']]));
    }

    public function test_fault_1_cash_never_goes_below_zero(): void
    {
        $cash = $this->moneyAccount(holds: '1000');
        $this->refuses('Not enough money in Main Cash', fn () => $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '5000'], ['credit', $cash->ledgerAccount, '5000']]));
        $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '1000'], ['credit', $cash->ledgerAccount, '1000']]);
        $this->assertSame('0.00', $this->balanceOf($cash->ledgerAccount));
    }

    public function test_fault_2_a_backdated_entry_is_checked_on_its_own_date_and_every_later_date(): void
    {
        $cash = $this->moneyAccount();
        $capital = $this->ledger('3100');
        $rent = $this->ledger('5301');
        $this->postLines('2026-10-10', [['debit', $cash->ledgerAccount, '1000'], ['credit', $capital, '1000']]);
        $this->postLines('2026-10-20', [['debit', $rent, '900'], ['credit', $cash->ledgerAccount, '900']]);
        $this->postLines('2026-10-25', [['debit', $cash->ledgerAccount, '5000'], ['credit', $capital, '5000']]);

        // Own date: no money yet on 5 October.
        $this->refuses('on 05 Oct 2026', fn () => $this->postLines('2026-10-05', [['debit', $rent, '10'], ['credit', $cash->ledgerAccount, '10']]));
        // Later date: fine on 15 October itself, but 20 October would become negative although today's balance is 5,100.
        $this->refuses('on 20 Oct 2026', fn () => $this->postLines('2026-10-15', [['debit', $rent, '200'], ['credit', $cash->ledgerAccount, '200']]));
        $this->postLines('2026-10-15', [['debit', $rent, '100'], ['credit', $cash->ledgerAccount, '100']]);
    }

    public function test_a_bank_account_may_use_its_overdraft_limit_but_not_more(): void
    {
        $bank = $this->moneyAccount('HBL', 'Bank', '100', overdraft: '500');
        $rent = $this->ledger('5301');
        $this->refuses('Available: PKR 600.00', fn () => $this->postLines('2026-11-10', [['debit', $rent, '600.01'], ['credit', $bank->ledgerAccount, '600.01']]));
        $this->postLines('2026-11-10', [['debit', $rent, '600'], ['credit', $bank->ledgerAccount, '600']]);
        $this->assertSame('-500.00', $this->balanceOf($bank->ledgerAccount));
    }

    public function test_reversing_a_receipt_that_was_already_spent_is_refused(): void
    {
        $cash = $this->moneyAccount();
        $in = $this->postLines('2026-11-01', [['debit', $cash->ledgerAccount, '1000'], ['credit', $this->ledger('3100'), '1000']]);
        $this->postLines('2026-11-02', [['debit', $this->ledger('5301'), '800'], ['credit', $cash->ledgerAccount, '800']]);
        $this->refuses('Not enough money', fn () => app(PostingService::class)->reverse($in, '2026-11-05', 'wrong'));
    }

    public function test_fault_3_a_locked_period_refuses_postings_and_reversals_into_it(): void
    {
        $cash = $this->moneyAccount(holds: '1000');
        $entry = $this->postLines('2026-10-10', [['debit', $this->ledger('5301'), '100'], ['credit', $cash->ledgerAccount, '100']]);
        FiscalPeriod::query()->where('name', 'Oct 2026')->update(['status' => 'Locked']);

        $this->refuses('is locked', fn () => $this->postLines('2026-10-31', [['debit', $this->ledger('5301'), '1'], ['credit', $cash->ledgerAccount, '1']]));
        $this->refuses('is locked', fn () => app(PostingService::class)->reverse($entry, '2026-10-31', 'x'));

        app(PostingService::class)->reverse($entry, '2026-11-02', 'wrong amount');
        $this->assertSame('900.00', $this->balanceOf($cash->ledgerAccount, '2026-10-31'), 'the closed month keeps its closing balance');
        $this->assertSame('1000.00', $this->balanceOf($cash->ledgerAccount));
    }

    public function test_future_dates_and_dates_without_a_financial_year_are_refused(): void
    {
        $lines = [['debit', $this->ledger('5301'), '1'], ['credit', $this->ledger('3100'), '1']];
        $this->refuses('in the future', fn () => $this->postLines('2026-11-21', $lines));
        $this->refuses('No financial year', fn () => $this->postLines('2020-01-01', $lines));
    }

    public function test_fault_5_foreign_money_is_never_added_at_face_value(): void
    {
        $usd = $this->moneyAccount('USD Account', 'Bank', '100', 'USD', '280');
        $this->refuses('is a USD account', fn () => $this->postLines('2026-11-10', [['debit', $usd->ledgerAccount, '100'], ['credit', $this->ledger('3100'), '100']]));
        $this->assertSame('28000.00', $this->balanceOf($usd->ledgerAccount), 'the books are in PKR');
        $this->assertSame('100.00', app(BalanceService::class)->cash($usd));
        $this->refuses('has no exchange rate', fn () => $this->postLines('2026-11-10', [['debit', $usd->ledgerAccount, '100', ['currency' => 'USD', 'fc' => '1', 'rate' => '0']], ['credit', $this->ledger('3100'), '100']]));
    }

    public function test_the_same_event_can_be_posted_only_once(): void
    {
        $lines = [['debit', $this->ledger('5301'), '1'], ['credit', $this->ledger('3100'), '1']];
        $entry = $this->postLines('2026-11-10', $lines, key: 'voucher:1:post');
        $this->refuses('already been posted', fn () => $this->postLines('2026-11-10', $lines, key: 'voucher:1:post'));

        app(PostingService::class)->reverse($entry, '2026-11-11', 'x');
        $this->refuses('already been reversed', fn () => app(PostingService::class)->reverse($entry, '2026-11-11', 'x'));
    }

    public function test_posted_entries_are_immutable_and_reversals_mirror_them(): void
    {
        $customer = Customer::create(['customer_name' => 'Acme', 'contact_person' => 'A', 'status' => true]);
        $party = ['party_type' => 'customer', 'party_id' => $customer->id];
        $entry = $this->postLines('2026-11-10', [['debit', $this->ledger('receivables'), '280000', $party + ['currency' => 'USD', 'fc' => '1000', 'rate' => '280']], ['credit', $this->ledger('inspection_income'), '280000']]);

        foreach ([fn () => $entry->update(['narration' => 'x']), fn () => $entry->delete(), fn () => $entry->lines->first()->update(['debit' => '1']), fn () => $entry->lines->first()->delete()] as $change) {
            $this->refuses('can\'t be changed or deleted', $change);
        }

        $reversal = app(PostingService::class)->reverse($entry, '2026-11-15', 'wrong customer');
        $other = $this->postLines('2026-11-10', [['debit', $this->ledger('5301'), '1'], ['credit', $this->ledger('3100'), '1']]);
        $this->refuses('before the date', fn () => app(PostingService::class)->reverse($other, '2026-11-09', 'x'));
        $this->refuses('can\'t be reversed', fn () => app(PostingService::class)->reverse($reversal, '2026-11-15', 'x'));
        $this->assertSame('0.00', app(BalanceService::class)->party($this->ledger('receivables'), $customer->id));
        $this->assertSame('0.00', app(BalanceService::class)->balanceFc($this->ledger('receivables'), null, 'USD'));
        $this->assertBooksBalance();
    }

    public function test_money_is_exact(): void
    {
        $this->assertSame('0.30', Money::add('0.1', '0.2'));
        $this->assertSame('1.01', Money::mul('1.005', '1'));
        $this->assertSame('-1.01', Money::mul('-1.005', '1'));
        $this->assertSame('33.33', Money::share('100', '1', '3'));
        $this->assertSame('9,999,999,999,999.99', Money::format('9999999999999.99'));
        $this->assertSame('1,500.00 Cr', Money::drCr('-1500'));
    }
}
