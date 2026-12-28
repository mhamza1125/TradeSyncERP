<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\CreditNote;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Accounting\DocumentWorkflow;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\Money;
use App\Services\Accounting\SettlementService;
use App\Services\Accounting\VoucherService;
use App\Services\Finance\CustomerInvoiceService;
use App\Services\Finance\SupplierBillService;
use App\Services\NumberSequenceService;
use App\Services\Payroll\LoanService;
use App\Services\Payroll\PayrollPaymentService;
use App\Services\Payroll\PayrollService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo accounting data, July to December 2026, for previewing vouchers, invoices, receipts, bills,
 * loans, payroll and the financial reports. Everything goes through the app's own services, so it
 * is posted exactly as the screens would post it, maker and checker included.
 *
 * Not called by DatabaseSeeder. Run it on purpose, on a local or testing database only:
 *   php artisan db:seed --class=AccountingDemoSeeder
 *
 * Every record it creates starts with "Demo", and it uses its own cash and bank accounts,
 * customers, suppliers and employees, so it never touches real balances. It runs once: a second
 * run sees the demo bank account in use and stops. It deletes nothing.
 */
class AccountingDemoSeeder extends Seeder
{
    private User $maker;

    private User $checker;

    /** @var array<string, Account> */
    private array $acc = [];

    /** @var array<string, Model> */
    private array $party = [];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('AccountingDemoSeeder runs only when APP_ENV is local or testing. Nothing was seeded.');

            return;
        }
        if (Voucher::query()->whereHas('account', fn ($q) => $q->where('account_name', 'Demo Meezan Bank'))->exists()) {
            $this->command?->info('The accounting demo data is already there. Nothing was seeded.');

            return;
        }
        foreach (['RolesAndPermissionsSeeder', 'ChartOfAccountsSeeder', 'HrSetupSeeder'] as $needed) {
            $this->call(__NAMESPACE__.'\\'.$needed); // additive; the demo needs the accounts and HR lists
        }

        // Laravel lifts $fillable while seeding; the services expect it, as they get it from the screens.
        Model::reguard();
        // One transaction: if any step is refused, nothing is left behind.
        DB::transaction(function () {
            $this->people();
            app(FiscalCalendarService::class)->ensureYearFor('2026-07-01');
            $this->masters();
            $this->openingBalances();
            $this->monthlyExpenses();
            $this->customers();
            $this->suppliers();
            $this->transfersAndJournals();
            $this->staff();
            $this->workflowExamples();
        });
        Model::unguard();
        Auth::guard('web')->logout();

        $this->command?->info('Accounting demo data seeded: '.Voucher::query()->whereIn('account_id', collect($this->acc)->pluck('id'))->count().' vouchers on the demo accounts.');
    }

    // ── Who enters and who approves ──────────────────────────────────────────

    private function people(): void
    {
        $this->maker = User::role('Admin')->where('status', true)->orderBy('id')->firstOrFail();
        // The second person of maker-checker. Inactive, so it can't sign in.
        $this->checker = User::firstOrCreate(['email' => 'demo.checker@example.invalid'], [
            'name' => 'Demo Checker', 'password' => Str::random(40), 'status' => false,
        ]);
        Auth::guard('web')->setUser($this->maker);
    }

    private function post(Model $document): void
    {
        app(DocumentWorkflow::class)->approveAndPost($document, $this->checker);
    }

    // ── Accounts and parties ─────────────────────────────────────────────────

    private function masters(): void
    {
        $this->acc['cash'] = Account::firstOrCreate(['account_name' => 'Demo Cash'], ['account_type' => 'Cash', 'currency' => 'PKR', 'status' => true]);
        $this->acc['bank'] = Account::firstOrCreate(['account_name' => 'Demo Meezan Bank'], ['account_type' => 'Bank', 'currency' => 'PKR', 'account_number' => 'DEMO-0101-2233445', 'status' => true]);
        $this->acc['usd'] = Account::firstOrCreate(['account_name' => 'Demo USD Account'], ['account_type' => 'Bank', 'currency' => 'USD', 'account_number' => 'DEMO-USD-778899', 'status' => true]);

        $currency = fn (string $code) => Currency::query()->where('currency_code', $code)->value('id');
        foreach ([
            'summit' => ['Demo Summit Outfitters Inc', 'USD', 'James Carter'],
            'nordic' => ['Demo Nordic Apparel AB', 'EUR', 'Elsa Lindqvist'],
            'lakeside' => ['Demo Lakeside Retail Ltd', 'GBP', 'Oliver Grant'],
        ] as $key => [$name, $code, $contact]) {
            $this->party[$key] = Customer::firstOrCreate(['customer_name' => $name], ['contact_person' => $contact, 'currency_id' => $currency($code), 'status' => true]);
        }
        foreach ([
            'officemart' => ['Demo Office Mart', 'Lahore'],
            'power' => ['Demo City Power Services', 'Lahore'],
        ] as $key => [$name, $city]) {
            $this->party[$key] = Supplier::firstOrCreate(['name' => $name], ['is_vendor' => true, 'is_factory' => false, 'city' => $city, 'country' => 'Pakistan', 'status' => true]);
        }

        $department = fn (string $name) => Department::firstOrCreate(['name' => $name])->id;
        $designation = fn (string $name) => Designation::firstOrCreate(['name' => $name])->id;
        foreach ([
            'ayesha' => ['Demo Ayesha Khan', 'Quality Control', 'QC Associate', '85000'],
            'bilal' => ['Demo Bilal Ahmed', 'Quality Control', 'QC Auditor', '120000'],
            'sana' => ['Demo Sana Iqbal', 'Administration', 'Administration Department', '70000'],
        ] as $key => [$name, $dept, $role, $basic]) {
            $employee = Employee::firstOrCreate(['employee_name' => $name], [
                'department' => $dept, 'designation' => $role, 'department_id' => $department($dept), 'designation_id' => $designation($role),
                'phone' => '0300-0000000', 'joining_date' => '2026-01-01', 'status' => true, 'employee_type' => 'PERMANENT',
            ]);
            if ($employee->salaries()->doesntExist()) {
                $employee->salaries()->create(['effective_from' => '2026-01-01', 'basic' => $basic]);
            }
            $this->party[$key] = $employee;
        }
    }

    private function ledger(string $code): int
    {
        return LedgerAccount::query()->where('code', $code)->valueOrFail('id');
    }

    /** A voucher entered on the voucher screen, then approved by the checker and posted. */
    private function voucher(array $data, bool $post = true): Voucher
    {
        $voucher = app(VoucherService::class)->save($data);
        if ($post) {
            $this->post($voucher);
        }

        return $voucher->refresh();
    }

    // ── 1 July: what the business starts with ───────────────────────────────

    private function openingBalances(): void
    {
        $this->voucher(['type' => 'OB', 'voucher_date' => '2026-07-01', 'narration' => 'Demo opening balances on 1 July 2026', 'lines' => [
            ['ledger_account_id' => $this->acc['cash']->ledger_account_id, 'debit' => '250000', 'description' => 'Cash in hand'],
            ['ledger_account_id' => $this->acc['bank']->ledger_account_id, 'debit' => '4000000', 'description' => 'Bank statement balance'],
            ['ledger_account_id' => $this->acc['usd']->ledger_account_id, 'debit' => '12000', 'exchange_rate' => '278.50', 'description' => 'USD 12,000 at 278.50'],
            ['ledger_account_id' => $this->ledger('1610'), 'debit' => '1200000', 'description' => 'Inspection equipment'],
            ['ledger_account_id' => $this->ledger('1620'), 'debit' => '350000', 'description' => 'Office furniture'],
        ]]);
    }

    // ── Rent, internet and running costs, every month ───────────────────────

    private function monthlyExpenses(): void
    {
        $cheque = 100200;
        foreach (['07', '08', '09', '10', '11', '12'] as $i => $m) {
            $month = date('F Y', strtotime("2026-{$m}-01"));
            $this->voucher(['type' => 'BPV', 'voucher_date' => "2026-{$m}-03", 'account_id' => $this->acc['bank']->id, 'paid_to' => 'Gulberg Properties',
                'cheque_no' => (string) ++$cheque, 'cheque_date' => "2026-{$m}-03", 'narration' => "Office rent for {$month}",
                'lines' => [['ledger_account_id' => $this->ledger('5301'), 'amount' => '180000', 'description' => 'Office 2, Gulberg III']]]);
            $this->voucher(['type' => 'BPV', 'voucher_date' => "2026-{$m}-06", 'account_id' => $this->acc['bank']->id, 'paid_to' => 'Nayatel',
                'cheque_no' => "IBFT-26{$m}06-".(4410 + $i), 'narration' => "Internet and phone for {$month}",
                'lines' => [['ledger_account_id' => $this->ledger('5305'), 'amount' => '14500', 'description' => 'Fibre 100 Mbps and two lines']]]);
            // One cash voucher split over several accounts.
            $this->voucher(['type' => 'CPV', 'voucher_date' => "2026-{$m}-12", 'account_id' => $this->acc['cash']->id, 'paid_to' => 'Various',
                'narration' => "Petty expenses, first half of {$month}", 'lines' => [
                    ['ledger_account_id' => $this->ledger('5303'), 'amount' => (string) (8200 + $i * 350), 'description' => 'Petrol for inspection visits'],
                    ['ledger_account_id' => $this->ledger('5306'), 'amount' => (string) (3100 + $i * 120), 'description' => 'Stationery and printing'],
                    ['ledger_account_id' => $this->ledger('5308'), 'amount' => '2400', 'description' => 'Tea and refreshments'],
                ]]);
        }
    }

    // ── Customers: invoices, receipts, a credit note ────────────────────────

    private function invoice(string $customer, string $currency, string $rate, string $date, string $due, string $amount, string $po): CustomerInvoice
    {
        $invoice = app(CustomerInvoiceService::class)->save([
            'customer_id' => $this->party[$customer]->id, 'currency_code' => $currency, 'exchange_rate' => $rate,
            'invoice_date' => $date, 'due_date' => $due, 'tax_amount' => '0', 'discount_amount' => '0',
            'remarks' => 'Demo inspection services', 'items' => [['amount' => $amount, 'po_invoice_no' => $po, 'item_date' => $date]],
        ]);
        $this->post($invoice);

        return $invoice->refresh();
    }

    private function receipt(string $customer, array $data): void
    {
        $settlement = app(SettlementService::class)->create($data + ['party_type' => 'customer', 'party_id' => $this->party[$customer]->id, 'kind' => 'money']);
        $this->post($settlement->voucher);
    }

    private function customers(): void
    {
        // Paid in full into the USD account, at a better rate than the invoice: exchange gain.
        $summit1 = $this->invoice('summit', 'USD', '278.00', '2026-07-15', '2026-08-14', '4500', 'PO-SUM-2207');
        $this->receipt('summit', ['settle_date' => '2026-08-10', 'account_id' => $this->acc['usd']->id, 'currency' => 'USD', 'exchange_rate' => '280.00',
            'amount' => '4500', 'allocations' => [$summit1->id => '4500'], 'cheque_no' => 'SWIFT-SUM-0810', 'remarks' => "Payment for {$summit1->invoice_number}"]);

        // EUR invoice received into the PKR bank: the customer withholds tax and the bank keeps a charge.
        $nordic = $this->invoice('nordic', 'EUR', '301.00', '2026-08-05', '2026-09-04', '3200', 'PO-NOR-118');
        $this->receipt('nordic', ['settle_date' => '2026-09-12', 'account_id' => $this->acc['bank']->id, 'currency' => 'EUR', 'exchange_rate' => '305.00',
            'amount' => '3168', 'withholding_tax' => '32', 'bank_charges' => '2500', 'allocations' => [$nordic->id => '3200'],
            'cheque_no' => 'SWIFT-NOR-0912', 'remarks' => "Payment for {$nordic->invoice_number}, 1% tax withheld"]);

        // Part paid, then a credit note: stays partly open in the receivables ageing.
        $lakeside = $this->invoice('lakeside', 'GBP', '352.00', '2026-09-20', '2026-10-20', '2000', 'PO-LAK-77');
        $this->receipt('lakeside', ['settle_date' => '2026-10-25', 'account_id' => $this->acc['bank']->id, 'currency' => 'GBP', 'exchange_rate' => '355.00',
            'amount' => '1200', 'allocations' => [$lakeside->id => '1200'], 'cheque_no' => 'SWIFT-LAK-1025', 'remarks' => "Part payment for {$lakeside->invoice_number}"]);
        $note = CreditNote::create([
            'customer_invoice_id' => $lakeside->id, 'number' => app(NumberSequenceService::class)->document('CN', 'credit_note', '2026-10-30'),
            'credit_date' => '2026-10-30', 'amount' => '100', 'tax_amount' => '0', 'ledger_account_id' => $this->ledger('4100'),
            'reason' => 'Re-inspection fee waived as agreed', 'base_amount' => Money::mul('100', $lakeside->exchange_rate),
            'doc_status' => 'Draft', 'created_by' => $this->maker->id,
        ]);
        $this->post($note);

        // Not paid and past its due date: overdue.
        $this->invoice('summit', 'USD', '281.00', '2026-11-10', '2026-12-10', '3000', 'PO-SUM-2311');

        // An advance: money before any invoice.
        $this->receipt('nordic', ['settle_date' => '2026-12-05', 'account_id' => $this->acc['bank']->id, 'currency' => 'EUR', 'exchange_rate' => '308.00',
            'amount' => '500', 'allocations' => [], 'cheque_no' => 'SWIFT-NOR-1205', 'remarks' => 'Advance for the January inspections']);
    }

    // ── Suppliers: bills and a payment ──────────────────────────────────────

    private function bill(string $supplier, string $date, string $due, string $reference, array $lines): SupplierBill
    {
        $bill = app(SupplierBillService::class)->save([
            'supplier_id' => $this->party[$supplier]->id, 'supplier_reference' => $reference, 'bill_date' => $date, 'due_date' => $due,
            'currency_code' => 'PKR', 'exchange_rate' => '1', 'remarks' => 'Demo bill', 'lines' => $lines,
        ]);
        $this->post($bill);

        return $bill->refresh();
    }

    private function suppliers(): void
    {
        $office = $this->bill('officemart', '2026-08-20', '2026-09-19', 'OM-5521', [
            ['ledger_account_id' => $this->ledger('5306'), 'description' => 'Printer toner and paper', 'amount' => '18500'],
            ['ledger_account_id' => $this->ledger('5304'), 'description' => 'Air-conditioner service', 'amount' => '24500'],
        ]);
        $payment = app(SettlementService::class)->create(['party_type' => 'supplier', 'party_id' => $this->party['officemart']->id, 'kind' => 'money',
            'settle_date' => '2026-09-05', 'account_id' => $this->acc['bank']->id, 'currency' => 'PKR', 'amount' => '43000',
            'allocations' => [$office->id => '43000'], 'cheque_no' => '100250', 'cheque_date' => '2026-09-05', 'remarks' => "Payment of {$office->number}"]);
        $this->post($payment->voucher);

        // Not paid yet: shows in the payables ageing.
        $this->bill('power', '2026-11-30', '2026-12-15', 'CPS-NOV-26', [
            ['ledger_account_id' => $this->ledger('5302'), 'description' => 'Electricity, November 2026', 'amount' => '42000'],
        ]);
    }

    // ── Moving money and month-end journals ─────────────────────────────────

    private function transfersAndJournals(): void
    {
        // Selling dollars: the PKR received differs from their average cost (exchange gain).
        $this->voucher(['type' => 'CONTRA', 'voucher_date' => '2026-09-01', 'account_id' => $this->acc['usd']->id, 'to_account_id' => $this->acc['bank']->id,
            'amount' => '2000', 'to_amount' => '562000', 'narration' => 'USD 2,000 sold to Meezan Bank at 281']);
        $this->voucher(['type' => 'CONTRA', 'voucher_date' => '2026-10-01', 'account_id' => $this->acc['bank']->id, 'to_account_id' => $this->acc['cash']->id,
            'amount' => '100000', 'cheque_no' => '100260', 'narration' => 'Cash withdrawn for petty expenses']);
        $this->voucher(['type' => 'JV', 'voucher_date' => '2026-11-30', 'narration' => 'Audit fee for 2026-27, accrued for half the year', 'lines' => [
            ['ledger_account_id' => $this->ledger('5308'), 'debit' => '60000', 'description' => 'Audit fee, July to December'],
            ['ledger_account_id' => $this->ledger('2140'), 'credit' => '60000', 'description' => 'Payable to the auditors'],
        ]]);
        $this->voucher(['type' => 'JV', 'voucher_date' => '2026-12-20', 'narration' => 'Depreciation, July to December 2026', 'lines' => [
            ['ledger_account_id' => $this->ledger('5309'), 'debit' => '95000', 'description' => '10% a year on equipment and furniture, half year'],
            ['ledger_account_id' => $this->ledger('1690'), 'credit' => '95000'],
        ]]);
    }

    // ── Staff: a loan, an advance and two payrolls ──────────────────────────

    private function staff(): void
    {
        $loans = app(LoanService::class);
        $loan = $loans->create(['kind' => 'loan', 'employee_id' => $this->party['bilal']->id, 'loan_date' => '2026-09-01', 'amount' => '60000', 'installment' => '10000',
            'first_month' => '2026-10', 'account_id' => $this->acc['bank']->id, 'reason' => 'Family wedding', 'cheque_no' => '100270', 'cheque_date' => '2026-09-01'], $this->maker);
        $this->post($loan->voucher);
        $advance = $loans->create(['kind' => 'advance', 'employee_id' => $this->party['ayesha']->id, 'loan_date' => '2026-11-05', 'amount' => '15000', 'installment' => '15000',
            'first_month' => '2026-11', 'account_id' => $this->acc['cash']->id, 'reason' => 'Medical expense'], $this->maker);
        $this->post($advance->voucher);

        $ids = [$this->party['ayesha']->id, $this->party['bilal']->id, $this->party['sana']->id];
        $payroll = app(PayrollService::class);
        $pay = app(PayrollPaymentService::class);
        foreach ([['2026-10', '2026-10-31', '2026-11-02', '100280'], ['2026-11', '2026-11-30', '2026-12-01', '100290']] as [$month, $runDate, $payDate, $cheque]) {
            $run = $payroll->create($month, $runDate, $ids, 'Demo payroll', $this->maker->id);
            $this->post($run);
            $payment = $pay->create($run->refresh(), ['account_id' => $this->acc['bank']->id, 'pay_date' => $payDate, 'cheque_no' => $cheque, 'cheque_date' => $payDate,
                'amounts' => $run->lines()->pluck('net', 'id')->all()], $this->maker);
            $this->post($payment->voucher);
        }
    }

    // ── One document at each step of the workflow ───────────────────────────

    private function workflowExamples(): void
    {
        $workflow = app(DocumentWorkflow::class);

        // Posted, then reversed with a reason.
        $wrong = $this->voucher(['type' => 'BPV', 'voucher_date' => '2026-12-02', 'account_id' => $this->acc['bank']->id, 'paid_to' => 'Gulberg Properties',
            'cheque_no' => '100300', 'narration' => 'Office rent for December 2026 (entered twice)', 'lines' => [['ledger_account_id' => $this->ledger('5301'), 'amount' => '180000']]]);
        $workflow->reverse($wrong, $this->checker, '2026-12-04', 'Rent for December was already paid with cheque 100206.');

        // Approved by the checker, waiting to be posted.
        $approved = $this->voucher(['type' => 'CPV', 'voucher_date' => '2026-12-18', 'account_id' => $this->acc['cash']->id, 'paid_to' => 'TCS Courier',
            'narration' => 'Courier of inspection samples to Karachi', 'lines' => [['ledger_account_id' => $this->ledger('5307'), 'amount' => '4800', 'description' => 'Three parcels']]], post: false);
        $workflow->approve($approved, $this->checker);

        // Still a draft.
        $this->voucher(['type' => 'BPV', 'voucher_date' => '2026-12-22', 'account_id' => $this->acc['bank']->id, 'paid_to' => 'Lab Tech Services',
            'cheque_no' => '100301', 'narration' => 'Calibration of measuring tapes and scales', 'lines' => [['ledger_account_id' => $this->ledger('5304'), 'amount' => '22000']]], post: false);
        app(CustomerInvoiceService::class)->save([
            'customer_id' => $this->party['nordic']->id, 'currency_code' => 'EUR', 'exchange_rate' => '308.00', 'invoice_date' => '2026-12-15', 'due_date' => '2027-01-14',
            'tax_amount' => '0', 'discount_amount' => '0', 'remarks' => 'Demo draft invoice', 'items' => [['amount' => '1500', 'po_invoice_no' => 'PO-NOR-131', 'item_date' => '2026-12-15']],
        ]);
    }
}
