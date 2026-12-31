<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreSettlementRequest;
use App\Models\Account;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\LedgerAccount;
use App\Models\Settlement;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\DocumentBalances;
use App\Services\Accounting\SettlementService;
use Illuminate\Http\Request;

/** Customer receipts (receipts.*) and supplier payments (supplier-payments.*). The route default "side" tells which. */
class SettlementController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly AccountingSettings $settings)
    {
        $this->middleware(function (Request $request, $next) {
            $side = $request->route('settlement')->party_type ?? $request->route()->defaults['side'];
            $action = in_array($request->route()->getActionMethod(), ['create', 'store'], true) ? 'create' : 'index';
            abort_unless($request->user()->can(($side === 'customer' ? 'customer-payments' : 'supplier-payments').".{$action}"), 403);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $side = $request->route()->defaults['side'];
        $settlements = Settlement::query()->where('party_type', $side)->with(['voucher', 'account', $side])
            ->when($request->party_id, fn ($q, $id) => $q->where('party_id', $id))
            ->when($request->status, fn ($q, $s) => $q->whereHas('voucher', fn ($q) => $q->where('doc_status', $s)))
            ->when($request->from_date, fn ($q, $d) => $q->where('settle_date', '>=', $d))
            ->when($request->to_date, fn ($q, $d) => $q->where('settle_date', '<=', $d))
            ->orderByDesc('settle_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.settlements.index', ['side' => $side, 'settlements' => $settlements, 'parties' => $this->parties($side)]);
    }

    public function create(Request $request, DocumentBalances $balances, SettlementService $service)
    {
        $side = $request->route()->defaults['side'];
        $kind = in_array($request->query('kind'), ['apply_advance', 'refund'], true) ? $request->query('kind') : 'money';
        $party = ($side === 'customer' ? Customer::query()->with('currency') : Supplier::query()->vendors())->find($request->integer('party_id'));
        $base = $this->settings->baseCurrency();
        $currency = $request->query('currency') ?: ($side === 'customer' && $party ? ($party->currency->currency_code ?? $base) : $base);

        return view('finance.settlements.create', [
            'side' => $side, 'kind' => $kind, 'party' => $party, 'currency' => $currency, 'base' => $base, 'today' => $this->settings->today(),
            'parties' => $this->parties($side),
            'currencies' => Currency::query()->where('status', true)->orderBy('currency_code')->pluck('currency_code', 'currency_code'),
            'accounts' => Account::query()->where('status', true)->whereIn('currency', [$base, $currency])->orderBy('account_name')->get(),
            'open' => $party && $kind !== 'refund' ? $balances->open($side === 'customer' ? CustomerInvoice::class : SupplierBill::class, null, $party->id, $currency) : collect(),
            'advance' => $party ? $service->advance($side, $party->id, $currency)[0] : '0.00',
            'selected' => $request->integer('document_id'),
            'deductionAccounts' => LedgerAccount::query()->manual()->where('type', 'Expense')->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label]),
            'defaultDeduction' => $this->settings->account('customer_deductions')->id,
        ]);
    }

    public function store(StoreSettlementRequest $request, SettlementService $service)
    {
        $settlement = $service->create($request->validated());

        return $this->saved(redirect()->route('settlements.show', $settlement), $settlement->voucher, "{$settlement->title()} saved as a draft: {$settlement->voucher->number}.");
    }

    public function show(Settlement $settlement)
    {
        $settlement->load(['voucher.creator', 'voucher.approvedBy', 'voucher.journalEntry', 'voucher.reversalEntry', 'account', 'allocations.document']);

        return view('finance.settlements.show', ['settlement' => $settlement, 'base' => $this->settings->baseCurrency()]);
    }

    private function parties(string $side)
    {
        return $side === 'customer'
            ? Customer::query()->orderBy('customer_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->display_name])
            : Supplier::query()->vendors()->orderBy('name')->pluck('name', 'id');
    }
}
