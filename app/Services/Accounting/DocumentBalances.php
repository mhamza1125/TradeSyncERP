<?php

namespace App\Services\Accounting;

use App\Models\CustomerInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What is still owed on invoices and bills, calculated from posted settlements and credit notes, today or on a past date. */
class DocumentBalances
{
    /** @return array{paid: string, credited: string, base: string} settled so far; base = PKR taken off the control account */
    public function settled(Model $document): array
    {
        // Shared locks read the latest committed rows, not this transaction's older snapshot.
        $a = $this->allocations($document::class)->where('a.document_id', $document->getKey())->sharedLock()
            ->selectRaw('COALESCE(SUM(a.amount), 0) AS fc, COALESCE(SUM(a.base_amount), 0) AS base')->first();
        $c = $document instanceof CustomerInvoice
            ? $this->credits()->where('c.customer_invoice_id', $document->getKey())->sharedLock()
                ->selectRaw('COALESCE(SUM(c.amount), 0) AS fc, COALESCE(SUM(c.base_amount), 0) AS base')->first()
            : null;

        return ['paid' => Money::of($a->fc), 'credited' => Money::of($c->fc ?? '0'), 'base' => Money::add($a->base, $c->base ?? '0')];
    }

    /** @return array{0: string, 1: string} owed in the document's currency, and its PKR book value */
    public function outstanding(Model $document): array
    {
        if (! $document->isPosted()) {
            return ['0.00', '0.00'];
        }
        $s = $this->settled($document);

        return [Money::sub($document->total_amount, $s['paid'], $s['credited']), Money::sub($document->base_total, $s['base'])];
    }

    /** PKR book value of $amount of the document. Settling all of it takes everything left, so no paisa stays behind. */
    public function bookValue(Model $document, string $amount): string
    {
        [$due, $base] = $this->outstanding($document);

        return Money::cmp($amount, $due) === 0 ? $base : Money::min($base, Money::mul($amount, $document->exchange_rate));
    }

    /** The last date on which anything settled this document, or null. */
    public function lastSettledOn(Model $document): ?string
    {
        $dates = $this->allocations($document::class, all: true)->where('a.document_id', $document->getKey())
            ->selectRaw('COALESCE(v.reversed_on, v.voucher_date) AS d')->pluck('d');
        if ($document instanceof CustomerInvoice) {
            $dates = $dates->merge($this->credits(all: true)->where('c.customer_invoice_id', $document->getKey())->selectRaw('COALESCE(c.reversed_on, c.credit_date) AS d')->pluck('d'));
        }

        return $dates->max();
    }

    /**
     * Documents with something owed on $date.
     *
     * @return Collection<int, object{id: int, party_id: int, number: string, date: string, due_date: ?string, currency: string, total: string, due: string, base: string}>
     */
    public function open(string $class, ?string $date = null, ?int $partyId = null, ?string $currency = null): Collection
    {
        [$table, $party, $day, $number] = $class === CustomerInvoice::class
            ? ['customer_invoices', 'customer_id', 'invoice_date', 'invoice_number']
            : ['supplier_bills', 'supplier_id', 'bill_date', 'number'];
        $allocated = $this->allocations($class, $date)->groupBy('a.document_id')->selectRaw('a.document_id AS id, SUM(a.amount) AS fc, SUM(a.base_amount) AS base');
        $credited = $this->credits($date)->groupBy('c.customer_invoice_id')->selectRaw('c.customer_invoice_id AS id, SUM(c.amount) AS fc, SUM(c.base_amount) AS base');
        $due = 'd.total_amount - COALESCE(s.fc, 0) - '.($class === CustomerInvoice::class ? 'COALESCE(k.fc, 0)' : '0');
        $base = 'd.base_total - COALESCE(s.base, 0) - '.($class === CustomerInvoice::class ? 'COALESCE(k.base, 0)' : '0');

        return $this->inForce(DB::table($table, 'd'), 'd', $day, $date)
            ->leftJoinSub($allocated, 's', 's.id', '=', 'd.id')
            ->when($class === CustomerInvoice::class, fn ($q) => $q->leftJoinSub($credited, 'k', 'k.id', '=', 'd.id'))
            ->when($partyId, fn ($q) => $q->where("d.{$party}", $partyId))
            ->when($currency, fn ($q) => $q->where('d.currency_code', $currency))
            ->whereRaw("({$due} <> 0 OR {$base} <> 0)")
            ->orderBy("d.{$day}")->orderBy('d.id')
            ->selectRaw("d.id, d.{$party} AS party_id, d.{$number} AS number, d.{$day} AS date, d.due_date, d.currency_code AS currency, d.total_amount AS total, {$due} AS due, {$base} AS base")
            ->get();
    }

    private function allocations(string $class, ?string $date = null, bool $all = false): Builder
    {
        $query = DB::table('settlement_allocations AS a')->join('settlements AS s', 's.id', '=', 'a.settlement_id')->join('vouchers AS v', 'v.id', '=', 's.voucher_id')
            ->where('a.document_type', $class);

        return $all ? $query->whereIn('v.doc_status', ['Posted', 'Reversed']) : $this->inForce($query, 'v', 'voucher_date', $date);
    }

    private function credits(?string $date = null, bool $all = false): Builder
    {
        $query = DB::table('credit_notes AS c');

        return $all ? $query->whereIn('c.doc_status', ['Posted', 'Reversed']) : $this->inForce($query, 'c', 'credit_date', $date);
    }

    /** Posted now, or posted and not yet reversed on $date. */
    private function inForce(Builder $query, string $alias, string $day, ?string $date): Builder
    {
        return $date === null
            ? $query->where("{$alias}.doc_status", 'Posted')
            : $query->whereIn("{$alias}.doc_status", ['Posted', 'Reversed'])->where("{$alias}.{$day}", '<=', $date)
                ->where(fn ($q) => $q->whereNull("{$alias}.reversed_on")->orWhere("{$alias}.reversed_on", '>', $date));
    }
}
