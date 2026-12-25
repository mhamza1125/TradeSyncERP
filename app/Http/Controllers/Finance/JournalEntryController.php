<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\Accounting\PartyNames;
use App\Support\DocumentLinks;
use Illuminate\Http\Request;

/** Posted journals, read-only. */
class JournalEntryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:journals.index');
    }

    public function index(Request $request)
    {
        $entries = JournalEntry::query()->withSum('lines', 'debit')->with(['reversedBy:id,reversal_of_id,number'])
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
                ->orWhere('reference', 'like', "%{$s}%")->orWhere('narration', 'like', "%{$s}%")))
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->when($request->from_date, fn ($q, $d) => $q->where('entry_date', '>=', $d))
            ->when($request->to_date, fn ($q, $d) => $q->where('entry_date', '<=', $d))
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $types = JournalEntry::query()->distinct()->orderBy('type')->pluck('type', 'type');

        return view('finance.journals.index', compact('entries', 'types'));
    }

    public function show(JournalEntry $journalEntry, PartyNames $parties)
    {
        $journalEntry->load(['lines.ledgerAccount', 'period', 'creator', 'reversalOf', 'reversedBy']);

        return view('finance.journals.show', ['entry' => $journalEntry, 'names' => $parties->forLines($journalEntry->lines),
            'sourceUrl' => DocumentLinks::url($journalEntry->source_type, $journalEntry->source_id)]);
    }
}
