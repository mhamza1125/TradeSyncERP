<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\DocumentWorkflow;
use App\Support\AmountInWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

class VoucherTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    private Account $cash;

    private Account $bank;

    /** Bank payments need a cheque or transfer reference that isn't used yet on the account. */
    private int $cheques = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->cash = $this->moneyAccount(holds: '100000');
        $this->bank = $this->moneyAccount('HBL', 'Bank', '500000');
    }

    private function save(array $data, ?string $error = null): ?Voucher
    {
        $response = $this->post(route('vouchers.store'), $this->asForm($data + ['voucher_date' => '2026-11-10', 'narration' => 'Test voucher', 'cheque_no' => 'CHQ-'.++$this->cheques]));
        if ($error) {
            $response->assertSessionHasErrors($error);

            return null;
        }
        $response->assertSessionHasNoErrors();

        return Voucher::query()->latest('id')->firstOrFail();
    }

    private function act(Voucher $voucher, string $action, array $data = [])
    {
        return $this->post(route('documents.action', ['vouchers', $voucher->id, $action]), $data);
    }

    private function postIt(Voucher $voucher): JournalEntry
    {
        $this->actingAs($this->approver);
        $this->act($voucher, 'approve-post')->assertSessionHas('success');
        $this->actingAs($this->admin);

        return $voucher->refresh()->journalEntry;
    }

    private function cpv(string $amount = '3000'): Voucher
    {
        return $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'paid_to' => 'PSO', 'lines' => [['ledger_account_id' => $this->ledger('5303')->id, 'amount' => $amount]]]);
    }

    public function test_a_cash_payment_with_several_lines_and_a_party(): void
    {
        $customer = Customer::create(['customer_name' => 'Acme', 'contact_person' => 'A', 'status' => true]);
        $v = $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'lines' => [
            ['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '50000'],
            ['ledger_account_id' => $this->ledger('5303')->id, 'amount' => '3000.50', 'party' => "customer:{$customer->id}", 'description' => 'Factory visit'],
            ['ledger_account_id' => '', 'amount' => ''],
        ]]);
        $this->assertSame(['Draft', '53000.50', null], [$v->doc_status, $v->total, $v->journal_entry_id]);
        $this->assertMatchesRegularExpression('/^CPV-2026-\d{5}$/', $v->number);
        $entry = $this->postIt($v);
        $this->assertSame(['5301 D 50000.00', '5303 D 3000.50', 'Main Cash C 53000.50'], $this->linesOf($entry));
        $this->assertSame($customer->id, $entry->lines[1]->party_id);
        $this->get(route('vouchers.show', $v))->assertOk()->assertSee('Factory visit')->assertSee('Acme');
        $this->get(route('vouchers.print', $v))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('vouchers.index', ['type' => 'CPV', 'status' => 'Posted']))->assertOk()->assertSee($v->number);
        $this->assertBooksBalance();
    }

    public function test_receipts_and_journals_post_the_right_way_round(): void
    {
        $crv = $this->save(['type' => 'CRV', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger('3100')->id, 'amount' => '500']]]);
        $this->assertSame(['3100 C 500.00', 'Main Cash D 500.00'], $this->linesOf($this->postIt($crv)));
        $brv = $this->save(['type' => 'BRV', 'account_id' => $this->bank->id, 'cheque_no' => 'CH-9', 'cheque_date' => '2026-11-09', 'lines' => [['ledger_account_id' => $this->ledger('4900')->id, 'amount' => '70']]]);
        $this->assertSame(['4900 C 70.00', 'HBL D 70.00'], $this->linesOf($this->postIt($brv)));
        $this->assertSame(['CH-9', '2026-11-09'], [$brv->cheque_no, $brv->cheque_date->toDateString()]);
        $jv = $this->save(['type' => 'JV', 'narration' => 'June electricity', 'lines' => [
            ['ledger_account_id' => $this->ledger('5302')->id, 'debit' => '12000'], ['ledger_account_id' => $this->ledger('2140')->id, 'credit' => '12000'],
        ]]);
        $this->assertSame(['5302 D 12000.00', '2140 C 12000.00'], $this->linesOf($this->postIt($jv)));
    }

    public function test_each_type_accepts_only_its_own_accounts(): void
    {
        $line = [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '1']];
        $this->save(['type' => 'CPV', 'account_id' => $this->bank->id, 'lines' => $line], 'account_id');
        $this->save(['type' => 'BRV', 'account_id' => $this->cash->id, 'lines' => $line], 'account_id');
        $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->bank->ledger_account_id, 'amount' => '1']]], 'lines.0.ledger_account_id');
        $jv = fn (int $a, string $d = '5', string $c = '5') => ['type' => 'JV', 'narration' => 'x y z', 'lines' => [['ledger_account_id' => $a, 'debit' => $d], ['ledger_account_id' => $this->ledger('3100')->id, 'credit' => $c]]];
        $this->save($jv($this->cash->ledger_account_id), 'lines.0.ledger_account_id');
        $this->save($jv($this->ledger('receivables')->id), 'lines.0.ledger_account_id');
        $this->save($jv($this->ledger('5300')->id), 'lines.0.ledger_account_id');
        $this->save($jv($this->ledger('5301')->id, '5', '6'), 'lines');
        $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '-5']]], 'lines.0.amount');
        $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '5']], 'voucher_date' => '2026-11-21'], 'voucher_date');

        // Fault 6: inactive cash/bank accounts are not accepted.
        $closed = $this->moneyAccount('Old till');
        $closed->update(['status' => false]);
        $this->save(['type' => 'CPV', 'account_id' => $closed->id, 'lines' => $line], 'account_id');
    }

    public function test_a_second_person_must_approve_when_the_setting_is_on(): void
    {
        $v = $this->cpv();
        $this->act($v, 'approve')->assertSessionHas('error');
        $this->assertTrue($v->refresh()->isDraft());

        // Whoever changed it last can't approve it either.
        $this->actingAs($this->approver);
        $this->put(route('vouchers.update', $v), ['voucher_date' => '2026-11-10', 'account_id' => $this->cash->id, 'narration' => 'Petrol', 'lines' => [['ledger_account_id' => $this->ledger('5303')->id, 'amount' => '9999']]])->assertSessionHasNoErrors();
        $this->act($v, 'approve')->assertSessionHas('error');

        $this->secondApprover(false);
        $this->act($v, 'approve')->assertSessionHas('success');
        $this->assertSame($this->approver->id, $v->refresh()->approved_by);
    }

    public function test_the_second_approver_is_switched_per_kind_of_document(): void
    {
        $v = $this->cpv();
        $settings = app(AccountingSettings::class);
        $map = collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($l, $k) => $settings->account($k)->id)->all();
        $approvals = array_fill_keys(array_keys(AccountingSettings::APPROVALS), 1);

        // Vouchers off, everything else on: the maker approves their own voucher.
        $this->put(route('accounting-settings.update'), ['year_start_month' => 7, 'timezone' => 'Asia/Karachi', 'map' => $map, 'approval' => ['vouchers' => 0] + $approvals])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $fresh = app(AccountingSettings::class);
        $this->assertFalse($fresh->secondApproverRequired('vouchers'));
        $this->assertTrue($fresh->secondApproverRequired('customer-invoices'));
        // No approval step at all: one Post button, and no approver is recorded.
        $this->get(route('vouchers.show', $v))->assertDontSee('Approve</button>', false)->assertSee('approve-post');
        $this->act($v, 'approve-post')->assertSessionHas('success');
        $this->assertTrue($v->refresh()->isPosted());
        $this->assertNull($v->approved_by);
        $this->get(route('vouchers.show', $v))->assertSee('Not required');
    }

    public function test_an_approved_voucher_must_return_to_draft_before_it_changes(): void
    {
        $v = $this->cpv();
        $this->actingAs($this->approver);
        $this->act($v, 'approve');
        $data = ['voucher_date' => '2026-11-10', 'account_id' => $this->cash->id, 'narration' => 'Petrol', 'lines' => [['ledger_account_id' => $this->ledger('5303')->id, 'amount' => '1']]];
        $this->put(route('vouchers.update', $v), $data)->assertSessionHas('error');
        $this->assertSame('3000.00', $v->refresh()->total);
        $this->act($v, 'unapprove');
        $this->assertNull($v->refresh()->approved_by);
        $this->put(route('vouchers.update', $v), $data)->assertSessionHasNoErrors();
        $this->assertSame('1.00', $v->refresh()->total);
    }

    public function test_double_submission_posts_once_and_a_posted_voucher_is_fixed(): void
    {
        $v = $this->cpv();
        $this->postIt($v);
        $count = JournalEntry::count();
        $this->actingAs($this->approver);
        foreach (['post', 'approve-post', 'cancel'] as $action) {
            $this->act($v, $action, ['reason' => 'again'])->assertSessionHas('error');
        }
        $this->assertSame($count, JournalEntry::count());
        foreach ([fn () => $v->fresh()->update(['total' => '1']), fn () => $v->fresh()->delete()] as $change) {
            try {
                $change();
                $this->fail('A posted voucher was changed');
            } catch (AccountingException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_reversal_needs_a_reason_and_date_and_restores_the_balance(): void
    {
        $v = $this->cpv();
        $this->postIt($v);
        $this->act($v, 'reverse', ['date' => '2026-11-15'])->assertSessionHasErrors('reason');
        $this->act($v, 'reverse', ['date' => '2026-11-15', 'reason' => 'Wrong amount'])->assertSessionHas('success');
        $v->refresh();
        $this->assertSame(['Reversed', '2026-11-15', 'Wrong amount'], [$v->doc_status, $v->reversed_on->toDateString(), $v->status_reason]);
        $this->assertSame('100000.00', $this->balanceOf($this->cash->ledgerAccount));
        $this->act($v, 'reverse', ['date' => '2026-11-15', 'reason' => 'Again'])->assertSessionHas('error');
    }

    public function test_fault_1_a_payment_above_the_balance_stays_approved_but_unposted(): void
    {
        $v = $this->cpv('100000.01');
        $this->actingAs($this->approver);
        $this->act($v, 'approve');
        $this->act($v, 'post')->assertSessionHas('error');
        $this->assertSame('Approved', $v->refresh()->doc_status);
        $this->assertSame('100000.00', $this->balanceOf($this->cash->ledgerAccount));
    }

    public function test_contra_between_the_same_and_different_currencies(): void
    {
        $usd = $this->moneyAccount('USD', 'Bank', '1000', 'USD', '280');
        $same = $this->save(['type' => 'CONTRA', 'account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '2500']);
        $this->assertSame(['HBL C 2500.00', 'Main Cash D 2500.00'], $this->linesOf($this->postIt($same)));

        // Fault 5: 100 USD used to arrive as 100 PKR.
        $data = ['type' => 'CONTRA', 'account_id' => $usd->id, 'to_account_id' => $this->bank->id, 'amount' => '100'];
        $this->save($data, 'to_amount');
        $sell = $this->save($data + ['to_amount' => '28500']);
        $this->assertSame(['USD C 28000.00', 'HBL D 28500.00', '4800 C 500.00'], $this->linesOf($this->postIt($sell)));
        $this->assertSame('900.00', app(BalanceService::class)->cash($usd));

        $buy = $this->save(['type' => 'CONTRA', 'account_id' => $this->bank->id, 'to_account_id' => $usd->id, 'amount' => '29000', 'to_amount' => '100']);
        $this->postIt($buy);
        $this->assertSame(['1000.00', '281000.00'], [app(BalanceService::class)->cash($usd), $this->balanceOf($usd->ledgerAccount)]);
        $this->save(['type' => 'CONTRA', 'account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '10', 'to_amount' => '9'], 'to_amount');
        $this->assertBooksBalance();
    }

    public function test_a_payment_from_a_foreign_account_uses_the_typed_rate_for_the_expense(): void
    {
        $usd = $this->moneyAccount('USD', 'Bank', '1000', 'USD', '280');
        $data = ['type' => 'BPV', 'account_id' => $usd->id, 'lines' => [['ledger_account_id' => $this->ledger('5307')->id, 'amount' => '100']]];
        $this->save($data, 'exchange_rate');
        $v = $this->save($data + ['exchange_rate' => '285']);
        $this->assertSame(['5307 D 28500.00', 'USD C 28000.00', '4800 C 500.00'], $this->linesOf($this->postIt($v)));
        $this->assertSame(['USD', '100.00', '285.000000', '28500.00'], [$v->lines[0]->currency, $v->lines[0]->debit, $v->lines[0]->exchange_rate, $v->lines[0]->base_debit]);
    }

    public function test_opening_balances_balance_to_equity(): void
    {
        $usd = $this->moneyAccount('USD', 'Bank', '0', 'USD');
        $till = $this->moneyAccount('Till');
        $v = $this->save(['type' => 'OB', 'narration' => 'Opening balances', 'voucher_date' => '2026-07-01', 'lines' => [
            ['ledger_account_id' => $usd->ledger_account_id, 'debit' => '100', 'exchange_rate' => '280'],
            ['ledger_account_id' => $till->ledger_account_id, 'debit' => '500'], ['ledger_account_id' => $this->ledger('3100')->id, 'credit' => '10000'],
        ]]);
        $entry = $this->postIt($v);
        $this->assertContains('3900 C 18500.00', $this->linesOf($entry));
        $this->assertSame('100.00', app(BalanceService::class)->cash($usd));
    }

    public function test_record_expense_shortcut_and_old_links(): void
    {
        $this->get(route('expenses.create'))->assertRedirect(route('vouchers.create', ['type' => 'EXPENSE']));
        $this->get('/transfers/create')->assertRedirect(route('vouchers.create', ['type' => 'CONTRA']));
        $this->get(route('expenses.index'))->assertOk();
        foreach (['EXPENSE', ...array_keys(Voucher::TYPES)] as $type) {
            $this->get(route('vouchers.create', ['type' => $type]))->assertOk();
        }
        $v = $this->save(['type' => 'EXPENSE', 'account_id' => $this->bank->id, 'lines' => [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '10']]]);
        $this->assertSame('BPV', $v->type);
        $this->get(route('vouchers.edit', $v))->assertOk();
    }

    public function test_every_action_needs_its_own_permission(): void
    {
        $v = $this->cpv();
        $this->actingAs($this->userWith('vouchers.index', 'vouchers.create'));
        $this->get(route('vouchers.index'))->assertOk();
        $this->get(route('vouchers.edit', $v))->assertForbidden();
        foreach (['approve', 'approve-post', 'unapprove', 'post', 'cancel', 'reverse'] as $action) {
            $this->act($v, $action)->assertForbidden();
        }
        $this->actingAs($this->userWith('vouchers.approve'));
        $this->act($v, 'approve-post')->assertForbidden();
        $this->act($v, 'approve')->assertSessionHas('success');
        $this->post('/documents/users/1/approve')->assertNotFound();
        $this->actingAs($this->userWith('vouchers.edit'));
        $this->post(route('vouchers.store'), [])->assertForbidden();
    }

    public function test_salary_vouchers_are_hidden_without_the_salary_permission(): void
    {
        $v = $this->cpv('77777');
        Voucher::query()->whereKey($v->id)->update(['purpose' => 'salary_advance', 'paid_to' => 'Ali Khan']);
        $this->actingAs($this->userWith('vouchers.index', 'vouchers.approve'));
        $this->get(route('vouchers.index'))->assertOk()->assertSee($v->number)->assertDontSee('77,777.00')->assertDontSee('Ali Khan');
        $this->get(route('vouchers.index', ['search' => 'Ali Khan']))->assertDontSee($v->number);
        $this->get(route('vouchers.show', $v))->assertForbidden();
        $this->get(route('vouchers.print', $v))->assertForbidden();
        $this->act($v, 'approve')->assertForbidden();
    }

    public function test_files_of_a_posted_voucher_cannot_be_removed(): void
    {
        $v = $this->cpv();
        $file = Attachment::create(['attachable_type' => Voucher::class, 'attachable_id' => $v->id, 'title' => 'Bill', 'file_name' => 'b.pdf', 'file_path' => 'x/b.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1, 'attachment_type' => 'document']);
        $this->postIt($v);
        $this->delete(route('attachments.destroy', $file))->assertSessionHas('error');
        $this->assertModelExists($file);
    }

    public function test_cancelling_keeps_the_voucher_and_posts_nothing(): void
    {
        $v = $this->cpv();
        $count = JournalEntry::count();
        $this->act($v, 'cancel', ['reason' => 'Not needed'])->assertSessionHas('success');
        $this->assertSame('Cancelled', $v->refresh()->doc_status);
        $this->assertSame($count, JournalEntry::count());
        $this->assertFalse(app(DocumentWorkflow::class)->canApprove($v, $this->admin));
    }

    /** The owner asked for less typing: the ledger names the accounts and the payee when no description is entered. */
    public function test_the_description_is_optional_and_the_ledger_still_says_what_it_was(): void
    {
        $this->secondApprover(false);
        $rent = $this->ledger('5301');
        $payment = $this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'narration' => '', 'paid_to' => 'Landlord', 'lines' => [['ledger_account_id' => $rent->id, 'amount' => '10']]]);
        $contra = $this->save(['type' => 'CONTRA', 'account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '10', 'narration' => '']);
        $journal = $this->save(['type' => 'JV', 'narration' => '', 'lines' => [['ledger_account_id' => $rent->id, 'debit' => '5'], ['ledger_account_id' => $this->ledger('5303')->id, 'credit' => '5']]]);
        foreach ([$payment, $contra, $journal] as $v) {
            $this->act($v, 'approve-post')->assertSessionHas('success');
        }
        $this->assertSame("{$rent->name}, to Landlord", $payment->refresh()->journalEntry->narration);
        $this->assertSame('Transfer from HBL to Main Cash', $contra->refresh()->journalEntry->narration);
        $this->assertStringContainsString($rent->name, $journal->refresh()->journalEntry->narration);
    }

    public function test_a_bank_payment_needs_a_cheque_reference_used_once_per_bank_account(): void
    {
        $line = [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '100']];
        $bpv = fn (Account $from, string $cheque, ?string $error = null) => $this->save(['type' => 'BPV', 'account_id' => $from->id, 'cheque_no' => $cheque, 'lines' => $line], $error);

        $bpv($this->bank, '', 'cheque_no');
        $first = $bpv($this->bank, 'CHQ 500');
        // The same reference again on the same account, with other spacing and capitals.
        $this->post(route('vouchers.store'), $this->asForm(['type' => 'BPV', 'voucher_date' => '2026-11-10', 'narration' => 'Rent', 'account_id' => $this->bank->id, 'cheque_no' => ' chq 500 ', 'lines' => $line]))
            ->assertSessionHasErrors(['cheque_no' => "Cheque or reference chq 500 is already used on {$first->number} from HBL."]);
        // The "Record expense" shortcut becomes a BPV for a bank account, so the same rules apply.
        $this->save(['type' => 'EXPENSE', 'account_id' => $this->bank->id, 'cheque_no' => '', 'lines' => $line], 'cheque_no');
        // Another bank account has its own cheque book.
        $this->assertNotNull($bpv($this->moneyAccount('UBL', 'Bank', '1000'), 'CHQ 500'));
        // Editing the voucher itself keeps its own number.
        $this->put(route('vouchers.update', $first), ['voucher_date' => '2026-11-10', 'account_id' => $this->bank->id, 'cheque_no' => 'CHQ 500', 'narration' => 'Rent', 'lines' => $line])
            ->assertSessionHasNoErrors();
        // A cancelled payment frees its number.
        $this->act($first, 'cancel', ['reason' => 'Cheque spoiled'])->assertSessionHas('success');
        $this->assertNotNull($bpv($this->bank, 'CHQ 500'));
        // Cash payments have no cheque.
        $this->assertNotNull($this->save(['type' => 'CPV', 'account_id' => $this->cash->id, 'cheque_no' => '', 'lines' => $line]));
    }

    public function test_the_form_says_the_related_party_is_for_reference_only(): void
    {
        $this->get(route('vouchers.create', ['type' => 'BPV']))->assertOk()
            ->assertSee('Related party')->assertSee('reference only')->assertSee('data-paid-to', false)->assertSee('data-party', false)
            ->assertSee(route('supplier-payments.create'), false)->assertSee(route('receipts.create'), false);
    }

    public function test_amount_in_words(): void
    {
        $this->assertSame('Rupees One Lakh Twenty Three Thousand Four Hundred Fifty Six and Fifty Paisa Only', AmountInWords::of('123456.50'));
        $this->assertSame('Rupees One Crore Only', AmountInWords::of('10000000'));
        $this->assertSame('USD One Million Two Hundred Thousand Only', AmountInWords::of('1200000', 'USD'));
        $this->assertSame('Rupees Zero and Five Paisa Only', AmountInWords::of('0.05'));
    }
}
