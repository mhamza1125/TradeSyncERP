<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** Working without approval, seeing the effect before posting, and vouchers with less typing. */
class DirectPostingTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '10000');
    }

    private function cpv(string $amount = '3000', array $extra = []): Voucher
    {
        $this->post(route('vouchers.store'), $this->asForm($extra + ['type' => 'CPV', 'voucher_date' => '2026-11-10', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger('5303')->id, 'amount' => $amount]]]))
            ->assertSessionHasNoErrors();

        return Voucher::query()->latest('id')->firstOrFail();
    }

    // ─── 1. Approval switched off ──────────────────────────────────────────────

    public function test_with_approval_off_save_and_post_reaches_the_ledger_in_one_step(): void
    {
        $this->secondApprover(false);
        $this->actingAs($this->userWith('vouchers.create', 'vouchers.index', 'vouchers.post')); // no approve permission needed
        $this->get(route('vouchers.create', ['type' => 'CPV']))->assertOk()->assertSee('Save &amp; post', false);
        $v = $this->cpv(extra: ['then' => 'post']);
        $this->assertSame('Posted', $v->doc_status);
        $this->assertSame('3000.00', $this->balanceOf('5303'));

        $draft = $this->cpv('100');
        $this->assertSame('Draft', $draft->doc_status);
        $this->get(route('vouchers.show', $draft))->assertDontSee('Approve</button>', false)->assertSee('not posted yet')->assertSee('Not required');
        $this->post(route('documents.action', ['vouchers', $draft->id, 'approve-post']))->assertSessionHas('success');
        $this->assertTrue($draft->refresh()->isPosted());
    }

    public function test_with_approval_on_nothing_is_posted_without_the_second_person(): void
    {
        $this->get(route('vouchers.create', ['type' => 'CPV']))->assertDontSee('Save &amp; post', false);
        $v = $this->cpv(extra: ['then' => 'post']); // a crafted request
        $this->assertSame('Draft', $v->doc_status);
        $this->actingAs($this->userWith('vouchers.post'));
        $this->post(route('documents.action', ['vouchers', $v->id, 'approve-post']))->assertForbidden();
    }

    public function test_without_the_post_permission_a_draft_stays_a_draft(): void
    {
        $this->secondApprover(false);
        $this->actingAs($this->userWith('vouchers.create', 'vouchers.index'));
        $this->get(route('vouchers.create', ['type' => 'CPV']))->assertDontSee('Save &amp; post', false);
        $v = $this->cpv(extra: ['then' => 'post']);
        $this->assertSame('Draft', $v->doc_status);
        $this->post(route('documents.action', ['vouchers', $v->id, 'approve-post']))->assertForbidden();
    }

    public function test_a_voucher_that_cannot_be_posted_is_kept_as_a_draft_with_the_reason(): void
    {
        $this->secondApprover(false);
        $this->cpv('50000', ['then' => 'post']);
        $this->assertStringContainsString('Not enough money', session('error'));
        $this->assertSame('Draft', Voucher::query()->sole()->doc_status);
        $this->assertBooksBalance();
    }

    public function test_receipts_invoices_loans_and_salaries_post_in_one_step_too(): void
    {
        $this->setUpHr();
        $this->secondApprover(false);
        $customer = $this->customer('Local', 'PKR');
        $invoice = $this->draftInvoice($customer, '500', 'PKR', null, ['then' => 'post']);
        $this->assertTrue($invoice->isPosted());
        $this->draftSettlement('customer', ['party_id' => $customer->id, 'account_id' => $this->cash->id, 'currency' => 'PKR', 'amount' => '500', 'allocations' => [$invoice->id => '500'], 'then' => 'post']);
        $this->assertSame('Paid', $invoice->refresh()->status);

        $e = $this->employee('Ali');
        $this->post(route('employee-loans.store'), ['kind' => 'loan', 'employee_id' => $e->id, 'loan_date' => '2026-10-01', 'amount' => '1000', 'installment' => '1000', 'first_month' => '2026-11', 'account_id' => $this->cash->id, 'then' => 'post'])->assertSessionHas('success');
        $this->assertSame('1000.00', $this->balanceOf('employee_loans'));
        $this->assertBooksBalance();
    }

    public function test_many_drafts_are_posted_at_once_and_one_failure_does_not_stop_the_rest(): void
    {
        $this->secondApprover(false);
        [$a, $big, $c] = [$this->cpv('100'), $this->cpv('99999'), $this->cpv('200')];
        $this->get(route('vouchers.index'))->assertSee('Post ticked vouchers');
        $this->post(route('vouchers.post-selected'), ['ids' => [$a->id, $big->id, $c->id]])->assertSessionHas('success', '2 vouchers posted.')->assertSessionHas('error');
        $this->assertSame(['Posted', 'Draft', 'Posted'], [$a->refresh()->doc_status, $big->refresh()->doc_status, $c->refresh()->doc_status]);
        $this->post(route('vouchers.post-selected'), ['ids' => [$a->id]])->assertSessionMissing('error'); // already posted: nothing happens twice
        $this->assertSame('300.00', $this->balanceOf('5303'));

        $this->secondApprover(true);
        $this->app->forgetScopedInstances();
        $mine = $this->cpv('5');
        $this->post(route('vouchers.post-selected'), ['ids' => [$mine->id]])->assertSessionHas('error');
        $this->actingAs($this->userWith('vouchers.index'))->post(route('vouchers.post-selected'), ['ids' => [$mine->id]])->assertForbidden();
    }

    // ─── 4 and 5. Drafts are outside the books; the preview shows their effect ──

    public function test_a_draft_is_in_no_report_until_it_is_posted_and_the_reports_say_so(): void
    {
        $v = $this->cpv();
        $dates = ['from' => '2026-11-01', 'to' => '2026-11-20'];
        foreach (['general-ledger' => ['ledger_account_id' => $this->ledger('5303')->id], 'day-book' => [], 'trial-balance' => []] as $report => $extra) {
            $this->get(route("reports.{$report}", $dates + $extra))->assertOk()->assertDontSee('3,000.00')->assertSee('1 document dated up to 20 Nov 2026 is not posted');
            $this->get(route("reports.{$report}", $dates + $extra + ['drafts' => 1]))->assertOk()->assertSee('3,000.00')->assertSee('including drafts, not final');
        }
        $this->get(route('reports.day-book', $dates + ['drafts' => 1]))->assertSee("DRAFT {$v->number}");
        $this->get(route('reports.trial-balance', $dates + ['drafts' => 1, 'format' => 'csv']))->assertOk();

        $this->postDocument('vouchers', $v);
        foreach (['day-book', 'trial-balance'] as $report) {
            $this->get(route("reports.{$report}", $dates))->assertSee('3,000.00')->assertDontSee('not posted, so not in this report');
        }
    }

    public function test_a_preview_shows_the_effect_and_changes_nothing(): void
    {
        $v = $this->cpv();
        $before = [JournalEntry::count(), $v->fresh()->getAttributes()];
        $this->get(route('documents.preview', ['vouchers', $v->id]))->assertOk()->assertSee('Nothing has been posted')
            ->assertSee('10,000.00 Dr')->assertSee('7,000.00 Dr')->assertSee('3,000.00 Dr');
        $this->assertSame($before, [JournalEntry::count(), $v->fresh()->getAttributes()]);

        // The real posting gives the number the preview used: nothing was consumed.
        $this->assertSame('JE-2026-00002', $this->postDocument('vouchers', $v)->number);
        $this->get(route('documents.preview', ['vouchers', $v->id]))->assertRedirect(route('vouchers.show', $v));

        $big = $this->cpv('50000');
        $this->get(route('documents.preview', ['vouchers', $big->id]))->assertOk()->assertSee('Not enough money in Main Cash');
        $this->get(route('reports.trial-balance', ['drafts' => 1]))->assertOk()->assertSee("Not included, {$big->number}")->assertDontSee('do not agree');
        $this->actingAs($this->userWith('vouchers.create'))->get(route('documents.preview', ['vouchers', $big->id]))->assertForbidden();
    }

    public function test_a_preview_does_not_show_salaries_without_permission(): void
    {
        $this->setUpHr();
        $loan = $this->loan($this->employee('Ali'), '6123', '6123', '2026-11', post: false);
        $this->actingAs($this->userWith('vouchers.index', 'finance-reports.index'));
        $this->get(route('documents.preview', ['vouchers', $loan->voucher_id]))->assertForbidden();
        $this->get(route('reports.day-book', ['from' => '2026-10-01', 'to' => '2026-10-31', 'drafts' => 1]))->assertOk()->assertDontSee('Ali')->assertDontSee($loan->number);
    }

    // ─── 2 and 6. Less to fill in ──────────────────────────────────────────────

    public function test_the_exchange_rate_is_offered_only_when_an_account_is_foreign(): void
    {
        foreach (['CPV', 'BPV', 'CRV', 'BRV', 'CONTRA', 'JV', 'OB', 'EXPENSE'] as $type) {
            $this->get(route('vouchers.create', ['type' => $type]))->assertOk()->assertDontSee('exchange_rate');
        }
        $this->moneyAccount('Dollar bank', 'Bank', currency: 'USD');
        $this->get(route('vouchers.create', ['type' => 'CPV']))->assertDontSee('exchange_rate'); // cash accounts are all in PKR
        $this->get(route('vouchers.create', ['type' => 'BPV']))->assertSee('data-show-if="foreign"', false);
        $this->get(route('vouchers.create', ['type' => 'CONTRA']))->assertSee('data-show-if="both-foreign"', false);
    }

    public function test_a_journal_voucher_needs_only_one_line_and_an_opposite_account(): void
    {
        [$rent, $petrol] = [$this->ledger('5301'), $this->ledger('5303')];
        $jv = fn (array $data) => $this->post(route('vouchers.store'), $this->asForm($data + ['type' => 'JV', 'voucher_date' => '2026-11-10']));
        $jv(['lines' => [['ledger_account_id' => $rent->id, 'debit' => '700']], 'balance_account_id' => $petrol->id])->assertSessionHasNoErrors();
        $this->assertSame(['5301 D 700.00', '5303 C 700.00'], $this->linesOf($this->postDocument('vouchers', Voucher::query()->latest('id')->first())));

        $jv(['lines' => [['ledger_account_id' => $rent->id, 'credit' => '250']], 'balance_account_id' => $petrol->id])->assertSessionHasNoErrors();
        $this->assertSame(['5301 C 250.00', '5303 D 250.00'], $this->linesOf($this->postDocument('vouchers', Voucher::query()->latest('id')->first())));

        // The books still balance: one side alone is refused, and the opposite account follows the usual rules.
        $jv(['lines' => [['ledger_account_id' => $rent->id, 'debit' => '700']]])->assertSessionHasErrors('lines');
        $jv(['lines' => [['ledger_account_id' => $rent->id, 'debit' => '700']], 'balance_account_id' => $this->cash->ledger_account_id])->assertSessionHasErrors('lines.1.ledger_account_id');
        $jv(['lines' => [['ledger_account_id' => $rent->id, 'debit' => 'abc']], 'balance_account_id' => $petrol->id])->assertSessionHasErrors();
        $this->get(route('vouchers.create', ['type' => 'JV']))->assertSee('Opposite account')->assertSee('lines[0][debit]', false)->assertDontSee('lines[1][debit]', false);
        $this->assertBooksBalance();
    }

    public function test_switching_every_approval_off_on_the_settings_page_is_saved(): void
    {
        $settings = app(AccountingSettings::class);
        $map = collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($l, $k) => $settings->account($k)->id)->all();
        $this->get(route('accounting-settings.edit'))->assertSee('name="approval[vouchers]" value="0"', false); // an unticked box is sent as 0
        $this->put(route('accounting-settings.update'), ['year_start_month' => 7, 'timezone' => 'Asia/Karachi', 'map' => $map, 'approval' => array_fill_keys(array_keys(AccountingSettings::APPROVALS), '0')])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        foreach (array_keys(AccountingSettings::APPROVALS) as $kind) {
            $this->assertFalse(app(AccountingSettings::class)->secondApproverRequired($kind), $kind);
        }
    }
}
