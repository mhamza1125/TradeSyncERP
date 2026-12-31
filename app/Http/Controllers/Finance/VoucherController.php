<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\AccountingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\DeleteSelectedVouchersRequest;
use App\Http\Requests\Finance\DocumentActionRequest;
use App\Http\Requests\Finance\PostSelectedVouchersRequest;
use App\Http\Requests\Finance\SaveVoucherRequest;
use App\Models\Account;
use App\Models\LedgerAccount;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\DocumentWorkflow;
use App\Services\Accounting\PartyNames;
use App\Services\Accounting\VoucherCleanup;
use App\Services\Accounting\VoucherService;
use App\Support\DocumentLinks;
use App\Support\PartyOptions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VoucherController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly AccountingSettings $settings, private readonly PartyNames $parties)
    {
        $this->middleware('permission:vouchers.index')->only(['index', 'show', 'print']);
        $this->middleware('permission:vouchers.create')->only(['create', 'store']);
        $this->middleware('permission:vouchers.edit')->only(['edit', 'update']);
        $this->middleware('permission:vouchers.post')->only('postSelected');
    }

    public function index(Request $request)
    {
        $vouchers = Voucher::query()->with(['account', 'toAccount', 'lines.ledgerAccount'])
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->when($request->status, fn ($q, $s) => $q->where('doc_status', $s))
            ->when($request->account_id, fn ($q, $a) => $q->where(fn ($q) => $q->where('account_id', $a)->orWhere('to_account_id', $a)))
            ->when($request->from_date, fn ($q, $d) => $q->where('voucher_date', '>=', $d))
            ->when($request->to_date, fn ($q, $d) => $q->where('voucher_date', '<=', $d))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('cheque_no', 'like', "%{$s}%")
                // Payee and text of salary vouchers can't be searched without the salary permission.
                ->orWhere(fn ($q) => $q->where(fn ($q) => $q->where('paid_to', 'like', "%{$s}%")->orWhere('narration', 'like', "%{$s}%"))
                    ->when(! $request->user()->can('salary-figures.view'), fn ($q) => $q->whereNotIn('purpose', Voucher::SALARY_PURPOSES)))))
            ->orderByDesc('voucher_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.vouchers.index', ['vouchers' => $vouchers, 'mayDelete' => app(VoucherCleanup::class)->allowedFor($request->user()), 'cleanupUntil' => app(VoucherCleanup::class)->until(), 'accounts' => Account::query()->orderBy('account_name')->pluck('account_name', 'id')]);
    }

    public function create(Request $request)
    {
        $type = (string) $request->query('type', 'CPV');
        abort_unless($type === 'EXPENSE' || isset(Voucher::TYPES[$type]), 404);

        return view('finance.vouchers.form', $this->formData($type, new Voucher(['voucher_date' => $this->settings->today()])));
    }

    public function store(SaveVoucherRequest $request, VoucherService $vouchers)
    {
        $voucher = $vouchers->save($request->validated());

        return $this->saved(redirect()->route('vouchers.show', $voucher), $voucher, "{$voucher->number} saved as a draft.");
    }

    /** Post many drafts at once, oldest first. Each one stands alone: one that can't be posted doesn't stop the others. */
    public function postSelected(PostSelectedVouchersRequest $request, DocumentWorkflow $workflow)
    {
        $user = $request->user();
        [$posted, $problems] = [0, []];
        foreach (Voucher::query()->whereKey($request->validated('ids'))->whereIn('doc_status', ['Draft', 'Approved'])->orderBy('voucher_date')->orderBy('id')->get() as $voucher) {
            if (! $voucher->visibleTo($user)) {
                continue;
            }
            try {
                if (! $voucher->isDraft()) {
                    $workflow->post($voucher, $user);
                } elseif ($user->can(DocumentActionRequest::permissionFor('vouchers', 'approve-post'))) {
                    $workflow->approveAndPost($voucher, $user);
                } else {
                    throw new AccountingException('It needs approval first.');
                }
                $posted++;
            } catch (AccountingException $e) {
                $problems[] = "{$voucher->number}: {$e->getMessage()}";
            }
        }
        $back = back();
        if ($posted) {
            $back->with('success', "{$posted} ".Str::plural('voucher', $posted).' posted.');
        }

        return $problems ? $back->with('error', count($problems).' not posted. '.implode(' ', $problems)) : $back;
    }

    /** Testing phase only (VoucherCleanup). Newest first, so a receipt goes after the payments made with its money. */
    public function deleteSelected(DeleteSelectedVouchersRequest $request, VoucherCleanup $cleanup)
    {
        [$deleted, $problems] = [0, []];
        foreach (Voucher::query()->whereKey($request->validated('ids'))->orderByDesc('voucher_date')->orderByDesc('id')->get() as $voucher) {
            try {
                $cleanup->delete($voucher, $request->user());
                $deleted++;
            } catch (AccountingException $e) {
                $problems[] = "{$voucher->number}: {$e->getMessage()}";
            }
        }
        $to = $deleted && $request->boolean('one') ? redirect()->route('vouchers.index') : back(); // its own page is gone
        if ($deleted) {
            $to->with('success', "{$deleted} ".Str::plural('voucher', $deleted).' deleted.');
        }

        return $problems ? $to->with('error', count($problems).' not deleted. '.implode(' ', $problems)) : $to;
    }

    public function show(Request $request, Voucher $voucher)
    {
        abort_unless($voucher->visibleTo($request->user()), 403);
        $voucher->load(['lines.ledgerAccount', 'account', 'toAccount', 'attachments', 'creator', 'approvedBy', 'postedBy', 'journalEntry', 'reversalEntry']);

        return view('finance.vouchers.show', ['voucher' => $voucher, 'mayDelete' => app(VoucherCleanup::class)->allowedFor($request->user()), 'names' => $this->parties->forLines($voucher->lines),
            'sourceUrl' => DocumentLinks::url($voucher->source_type, $voucher->source_id)]);
    }

    public function edit(Voucher $voucher)
    {
        if (! $voucher->isEditable()) {
            return redirect()->route('vouchers.show', $voucher)->with('error', "{$voucher->number} can't be changed.");
        }

        return view('finance.vouchers.form', $this->formData($voucher->type, $voucher->load('lines')));
    }

    public function update(SaveVoucherRequest $request, Voucher $voucher, VoucherService $vouchers)
    {
        $vouchers->save($request->validated(), $voucher);

        return $this->saved(redirect()->route('vouchers.show', $voucher), $voucher, "{$voucher->number} saved.");
    }

    public function print(Request $request, Voucher $voucher)
    {
        abort_unless($voucher->visibleTo($request->user()), 403);
        $voucher->load(['lines.ledgerAccount', 'account', 'toAccount', 'creator', 'approvedBy', 'postedBy']);

        return Pdf::loadView('exports.voucher-pdf', ['voucher' => $voucher, 'names' => $this->parties->forLines($voucher->lines)])
            ->setPaper('a4')->setOption('isRemoteEnabled', false)->stream("{$voucher->number}.pdf");
    }

    private function formData(string $type, Voucher $voucher): array
    {
        $kind = match ($type) {
            'CPV', 'CRV' => 'Cash', 'BPV', 'BRV' => 'Bank', default => null
        };
        $accounts = Account::query()->where('status', true)->when($kind, fn ($q) => $q->where('account_type', $kind))->orderBy('account_name')->get();
        $ledgers = match ($type) {
            // Opening balances may name cash and bank accounts; other vouchers name them in the header only.
            'OB' => LedgerAccount::query()->postable()->whereNull('party_type'),
            'EXPENSE' => LedgerAccount::query()->manual()->where('type', 'Expense'),
            default => LedgerAccount::query()->manual(),
        };

        return ['type' => $type, 'voucher' => $voucher, 'accounts' => $accounts, 'base' => $this->settings->baseCurrency(),
            'ledgers' => $ledgers->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label]), 'parties' => PartyOptions::grouped()];
    }
}
