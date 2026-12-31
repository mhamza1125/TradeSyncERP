<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\LedgerAccount;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\DocumentWorkflow;
use App\Services\Accounting\Money;
use App\Services\Accounting\PartyNames;
use App\Services\Accounting\PostingPreview;
use Illuminate\Http\Request;

/** What posting a draft would do to the day book, the ledgers and the trial balance, before anything is posted. */
class DocumentPreviewController extends Controller
{
    public function __invoke(Request $request, string $type, int $id, PostingPreview $preview, BalanceService $balances, PartyNames $parties)
    {
        $config = DocumentWorkflow::DOCUMENTS[$type];
        abort_unless($request->user()->can($config['permission'].'.index'), 403);
        $document = $config['model']::query()->findOrFail($id);
        abort_unless(! method_exists($document, 'visibleTo') || $document->visibleTo($request->user()), 403);
        if (! in_array($document->doc_status, ['Draft', 'Approved'], true)) {
            session()->reflash(); // "posted", after posting from this page

            return redirect()->route($config['show'], $document->getKey());
        }

        $data = $preview->with([$document], function () use ($document, $balances, $parties) {
            $entry = $document->fresh()->journalEntry;
            $lines = $entry?->lines()->with('ledgerAccount')->get() ?? collect();
            $cash = Account::query()->whereIn('ledger_account_id', $lines->pluck('ledger_account_id'))->pluck('id', 'ledger_account_id');
            $effects = $lines->groupBy('ledger_account_id')->map(function ($group) use ($balances) {
                /** @var LedgerAccount $account */
                $account = $group->first()->ledgerAccount;
                [$debit, $credit] = [Money::sum($group->pluck('debit')), Money::sum($group->pluck('credit'))];
                $after = $balances->balance($account);

                return ['account' => $account, 'before' => Money::sub($after, Money::sub($debit, $credit)), 'debit' => $debit, 'credit' => $credit, 'after' => $after];
            })->sortBy('account.code')->values();
            $isCash = fn ($l) => $cash->has($l->ledger_account_id);

            return ['lines' => $lines, 'names' => $parties->forLines($lines), 'effects' => $effects,
                'in' => Money::sum($lines->filter($isCash)->pluck('debit')), 'out' => Money::sum($lines->filter($isCash)->pluck('credit'))];
        });

        return view('finance.documents.preview', $data + ['document' => $document, 'type' => $type, 'date' => $document->{$config['date']}->toDateString(),
            'back' => route($config['show'], $document->getKey()), 'problem' => $preview->problems[0]['problem'] ?? null]);
    }
}
