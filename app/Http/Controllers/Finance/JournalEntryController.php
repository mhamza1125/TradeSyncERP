<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\Accounting\PartyNames;
use App\Services\Accounting\SalaryPrivacy;
use App\Support\DocumentLinks;
use Illuminate\Http\Request;

/** Posted journals, read-only. */
class JournalEntryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:journals.index');
    }

    public function index(Request $request, SalaryPrivacy $privacy)
    {
        $entries = JournalEntry::query()->withSum('lines', 'debit')->with(['reversedBy:id,reversal_of_id,number'])
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
                ->orWhere('reference', 'like', "%{$s}%")
                ->orWhere(fn ($q) => $q->where('narration', 'like', "%{$s}%")->when($privacy->applies(), fn ($q) => $privacy->scope($q, not: true)))))
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->when($request->from_date, fn ($q, $d) => $q->where('entry_date', '>=', $d))
            ->when($request->to_date, fn ($q, $d) => $q->where('entry_date', '<=', $d))
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $types = JournalEntry::query()->distinct()->orderBy('type')->pluck('type', 'type');

        // Like salary vouchers in the voucher list: listed, but without amount and text.
        $hidden = $privacy->applies() ? $privacy->scope(JournalEntry::query()->whereKey($entries->modelKeys()))->pluck('id')->flip() : collect();

        return view('finance.journals.index', compact('entries', 'types', 'hidden'));
    }

    public function show(JournalEntry $journalEntry, PartyNames $parties, SalaryPrivacy $privacy)
    {
        abort_if($privacy->applies() && $privacy->scope(JournalEntry::query()->whereKey($journalEntry->id))->exists(), 403);
        $journalEntry->load(['lines.ledgerAccount', 'period', 'creator', 'reversalOf', 'reversedBy']);

        return view('finance.journals.show', ['entry' => $journalEntry, 'names' => $parties->forLines($journalEntry->lines),
            'sourceUrl' => DocumentLinks::url($journalEntry->source_type, $journalEntry->source_id)]);
    }
}
