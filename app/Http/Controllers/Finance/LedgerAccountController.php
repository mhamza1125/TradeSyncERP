<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\AccountingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\SaveLedgerAccountRequest;
use App\Models\LedgerAccount;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\Money;
use Illuminate\Database\QueryException;

/** Chart of accounts. */
class LedgerAccountController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:ledger-accounts.index')->only('index');
        $this->middleware('permission:ledger-accounts.create')->only(['create', 'store']);
        $this->middleware('permission:ledger-accounts.edit')->only(['edit', 'update']);
        $this->middleware('permission:ledger-accounts.delete')->only('destroy');
    }

    public function index(BalanceService $balances)
    {
        // The whole tree on one page: a chart has tens to a few hundred accounts, never an unbounded list.
        $accounts = LedgerAccount::query()->with('cashBankAccount')->orderBy('code')->get();
        $sums = $balances->lines()->groupBy('jl.ledger_account_id')
            ->selectRaw('jl.ledger_account_id AS id, SUM(jl.debit - jl.credit) AS s')->pluck('s', 'id');
        $byParent = $accounts->groupBy(fn ($a) => $a->parent_id ?? 0);

        $rows = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$rows, $byParent, $sums): string {
            $total = '0.00';
            foreach ($byParent[$parent] ?? [] as $account) {
                $at = count($rows);
                $rows[] = ['account' => $account, 'depth' => $depth, 'balance' => '0.00'];
                $rows[$at]['balance'] = Money::add($sums[$account->id] ?? '0', $walk($account->id, $depth + 1));
                $total = Money::add($total, $rows[$at]['balance']);
            }

            return $total;
        };
        $walk(0, 0);

        return view('finance.chart.index', compact('rows'));
    }

    public function create()
    {
        return view('finance.chart.form', ['account' => new LedgerAccount(['is_active' => true]), 'groups' => $this->groups()]);
    }

    public function store(SaveLedgerAccountRequest $request, ChartOfAccountsService $chart)
    {
        $data = $request->validated();
        $parent = LedgerAccount::query()->findOrFail($data['parent_id']);
        $account = LedgerAccount::create([
            'type' => $parent->type, 'code' => $data['code'] ?? $chart->nextCode($parent), 'is_active' => true,
        ] + $data);

        return redirect()->route('ledger-accounts.index')->with('success', "Account {$account->label} created.");
    }

    public function edit(LedgerAccount $ledgerAccount)
    {
        return view('finance.chart.form', ['account' => $ledgerAccount, 'groups' => $this->groups($ledgerAccount->type)]);
    }

    public function update(SaveLedgerAccountRequest $request, LedgerAccount $ledgerAccount)
    {
        $ledgerAccount->update($request->validated());

        return redirect()->route('ledger-accounts.index')->with('success', "Account {$ledgerAccount->label} updated.");
    }

    /** Only an account that was never used can be deleted (the model refuses the rest); others are deactivated in Edit. */
    public function destroy(LedgerAccount $ledgerAccount)
    {
        try {
            $ledgerAccount->delete();
        } catch (QueryException) {
            // A draft voucher or bill still points at it.
            throw new AccountingException("{$ledgerAccount->label} is chosen on a draft or another record, so it can't be deleted. Deactivate it instead.");
        }

        return redirect()->route('ledger-accounts.index')->with('success', "Account {$ledgerAccount->label} deleted.");
    }

    private function groups(?string $type = null)
    {
        return LedgerAccount::query()->where('is_group', true)->when($type, fn ($q) => $q->where('type', $type))
            ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->label} ({$a->type})"]);
    }
}
