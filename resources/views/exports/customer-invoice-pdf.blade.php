<!DOCTYPE html>
<html lang="en">
<head>
<title>Invoice — {{ $invoice->invoice_number }}</title>
@include('exports.partials._pdf-head')
{{-- A customer-facing invoice, read top to bottom:
     1 title + invoice facts · 2 bill to / from · 3 items · 4 notes beside the totals · 5 terms ·
     6 payment details beside the signature and a closing line, pinned to the foot of the last page.
     Every amount is a stored figure; nothing is added up here. --}}
<style>
    .inv-head { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .inv-head td { vertical-align: top; }
    .inv-title { font-size: 20pt; font-weight: bold; color: #004E73; letter-spacing: 1px; line-height: 1.1; }
    .inv-title-sub { font-size: 7.5pt; color: #5B6470; text-transform: uppercase; letter-spacing: .5px; margin-top: 3px; }
    .inv-meta { border-collapse: collapse; margin-left: auto; }
    .inv-meta td { padding: 2px 0 2px 14px; font-size: 8.5pt; text-align: right; }
    .inv-meta .k { color: #5B6470; }
    .inv-meta .v { font-weight: bold; color: #1F2328; }

    .parties { width: 100%; border-collapse: collapse; margin-bottom: 14px; border-top: 1.5pt solid #004E73; }
    .parties td { width: 50%; vertical-align: top; padding: 9px 12px 0 0; }
    .parties td + td { padding: 9px 0 0 12px; }
    .p-label { font-size: 6.8pt; font-weight: bold; color: #5B6470; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
    .p-name { font-size: 10pt; font-weight: bold; color: #1F2328; }
    .p-line { font-size: 8pt; color: #3D444D; }

    .after-items { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .after-items > tbody > tr > td { vertical-align: top; }
    .notes { font-size: 8pt; color: #3D444D; padding-right: 18px; }
    .notes .p-label { margin-top: 6px; }
    .totals { width: 100%; border-collapse: collapse; }
    .totals td { padding: 4px 8px; font-size: 8.8pt; border-bottom: 1px solid #E5E7EB; }
    .totals td.amt { text-align: right; font-weight: bold; white-space: nowrap; }
    .totals tr.grand td { background: #F3F4F6; color: #004E73; font-size: 10.5pt; font-weight: bold; border-top: 1.2pt solid #004E73; border-bottom: 1.2pt solid #004E73; padding: 7px 8px; }
    .totals tr.due td { font-weight: bold; color: #1F2328; border-bottom: 1.2pt solid #1F2328; }
    .words { font-size: 7.5pt; font-style: italic; color: #5B6470; padding: 4px 8px 0; text-align: right; }

    /* The end of the invoice (payment details, signature, closing line) sits at the foot of the last
       page, as on a printed letterhead. The in-flow spacer reserves its height: when the items run
       long, the spacer moves to a new page and the block follows it there, so the two never overlap. */
    .inv-end-space { height: 215px; page-break-inside: avoid; }
    .inv-end { position: absolute; left: 0; right: 0; bottom: 0; }
    .closing { width: 100%; border-collapse: collapse; border-top: 1px solid #D0D7DE; }
    .closing > tbody > tr > td { vertical-align: top; padding-top: 10px; }
    .bank { border-collapse: collapse; width: 100%; }
    .bank td { font-size: 8pt; padding: 2px 0; vertical-align: top; }
    .bank td.k { color: #5B6470; width: 34%; }
    .bank td.v { font-weight: bold; color: #1F2328; }
    .sign { text-align: center; }
    .sign-line { border-top: 1px solid #1F2328; margin-top: 4px; padding-top: 3px; font-size: 7.5pt; color: #1F2328; font-weight: bold; }
    .sign-sub { font-size: 7pt; color: #5B6470; }
    .terms { margin-top: 14px; font-size: 7.5pt; color: #5B6470; }
    .terms-row { margin-top: 12px; }
    .thanks { margin-top: 10px; text-align: center; font-size: 8pt; color: #004E73; font-weight: bold; }
</style>
</head>
<body>
@php
    use App\Helpers\NumberToWords;
    $companySetting = \App\Models\CompanySetting::current();
    $signaturePath = public_path('assets/images/sign.png');
    $customer = $invoice->customer;
    $currency = $invoice->currency;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $words = NumberToWords::convert((float) $invoice->total_amount, NumberToWords::currencyName($currency), NumberToWords::subunitName($currency));
    $companyAddress = collect([$companySetting->address, $companySetting->city, $companySetting->country])->filter()->implode(', ');
    $companyIds = collect(['NTN' => $companySetting->ntn_number, 'STRN' => $companySetting->strn_number])->filter();
    $bank = $invoice->bank;
    $notPosted = $invoice->doc_status && $invoice->doc_status !== 'Posted';
@endphp
@include('exports.partials._pdf-watermark', ['status' => $invoice->doc_status])
@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')

{{-- 1. Title and the invoice's own facts --}}
<table class="inv-head">
    <tr>
        <td>
            <div class="inv-title">INVOICE</div>
            <div class="inv-title-sub">Tax invoice{{ $notPosted ? ' · '.$invoice->doc_status : '' }}</div>
        </td>
        <td>
            <table class="inv-meta">
                <tr><td class="k">Invoice no.</td><td class="v">{{ $invoice->invoice_number }}</td></tr>
                <tr><td class="k">Invoice date</td><td class="v">{{ $invoice->invoice_date->format('d M Y') }}</td></tr>
                @if($invoice->due_date)<tr><td class="k">Due date</td><td class="v">{{ $invoice->due_date->format('d M Y') }}</td></tr>@endif
                <tr><td class="k">Currency</td><td class="v">{{ $currency }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- 2. Who it is for, and who it is from --}}
<table class="parties">
    <tr>
        <td>
            <div class="p-label">Bill to</div>
            <div class="p-name">{{ $customer?->display_name ?? 'Deleted customer' }}</div>
            @if($customer?->contact_person)<div class="p-line">Attn: {{ $customer->contact_person }}</div>@endif
            @if($customer?->address)<div class="p-line">{{ $customer->address }}</div>@endif
        </td>
        <td>
            <div class="p-label">From</div>
            <div class="p-name">{{ $companySetting->company_name }}</div>
            @if($companyAddress)<div class="p-line">{{ $companyAddress }}</div>@endif
            @if($companySetting->phone || $companySetting->email)<div class="p-line">{{ collect([$companySetting->phone, $companySetting->email])->filter()->implode(' · ') }}</div>@endif
            @if($companyIds->isNotEmpty())<div class="p-line">{{ $companyIds->map(fn ($v, $k) => "$k: $v")->implode(' · ') }}</div>@endif
        </td>
    </tr>
</table>

{{-- 3. What is charged --}}
<table class="data-table data-table-fixed">
    <thead>
        <tr>
            <th style="width:5%">#</th>
            <th style="width:37%">Description</th>
            <th style="width:18%">Service</th>
            <th style="width:13%">PO / Ref.</th>
            <th style="width:12%">Date</th>
            <th class="text-right" style="width:15%">Amount</th>
        </tr>
    </thead>
    <tbody>
        @forelse($invoice->items as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            @if($item->is_fixed_charge)
            <td class="fw-bold">Fixed monthly charge</td>
            <td class="text-muted">—</td>
            <td class="text-muted">—</td>
            @else
            <td>
                @if($item->supplier)<span class="fw-bold">{{ Illuminate\Support\Str::limit($item->supplier->name, 40) }}</span>@endif
                @if($item->description)<div class="text-muted" style="font-size:7.5pt;">{{ Illuminate\Support\Str::limit($item->description, 90) }}</div>@endif
            </td>
            <td>{{ Illuminate\Support\Str::limit($item->inspectionType->name ?? '—', 24) }}</td>
            <td>{{ Illuminate\Support\Str::limit($item->po_invoice_no ?? '—', 18) }}</td>
            @endif
            <td>{{ $item->item_date ? $item->item_date->format('d M Y') : '—' }}</td>
            <td class="text-right fw-bold">{{ $fmt($item->amount) }}</td>
        </tr>
        @empty
        <tr><td colspan="6" class="no-data">No line items.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 4. Notes on the left, totals on the right --}}
<table class="after-items no-break">
    <tr>
        <td style="width:55%" class="notes">
            @if($invoice->remarks)
            <div class="p-label">Notes</div>
            <div>{{ $invoice->remarks }}</div>
            @endif
        </td>
        <td style="width:45%">
            <table class="totals">
                <tr><td>Subtotal</td><td class="amt">{{ $fmt($invoice->subtotal) }}</td></tr>
                @if($invoice->tax_amount > 0)<tr><td>Tax</td><td class="amt">{{ $fmt($invoice->tax_amount) }}</td></tr>@endif
                @if($invoice->discount_amount > 0)<tr><td>Discount</td><td class="amt">&minus; {{ $fmt($invoice->discount_amount) }}</td></tr>@endif
                <tr class="grand"><td>Total {{ $currency }}</td><td class="amt">{{ $fmt($invoice->total_amount) }}</td></tr>
                @if($invoice->amount_paid > 0)<tr><td>Paid</td><td class="amt">&minus; {{ $fmt($invoice->amount_paid) }}</td></tr>@endif
                @if($invoice->amount_paid > 0 || $invoice->amount_due != $invoice->total_amount)<tr class="due"><td>Balance due</td><td class="amt">{{ $fmt($invoice->amount_due) }}</td></tr>@endif
            </table>
            <div class="words">{{ $words }}</div>
        </td>
    </tr>
</table>

{{-- 5. Terms (Company Settings default terms), in the flow under the totals --}}
@if($companySetting->default_terms)
<div class="terms terms-row"><span class="fw-bold">Terms:</span> {!! nl2br(e($companySetting->default_terms)) !!}</div>
@endif


{{-- 6. Payment details (left) and signature (right), then the closing line: pinned to the foot of the last page --}}
<div class="inv-end-space"></div>
<div class="inv-end">
<table class="closing">
    <tr>
        <td style="width:60%; padding-right:18px;">
            @if($bank)
            <div class="p-label">Payment details — please transfer to</div>
            <table class="bank">
                @foreach(['Bank' => $bank->bank_name, 'Account title' => $bank->account_title, 'Account no.' => $bank->account_number, 'IBAN' => $bank->iban, 'SWIFT / BIC' => $bank->swift_code, 'Branch' => $bank->branch_name, 'CNIC' => $companySetting->registration_number] as $k => $v)
                @if(filled($v))<tr><td class="k">{{ $k }}</td><td class="v">{{ $v }}</td></tr>@endif
                @endforeach
            </table>
            @endif
        </td>
        <td style="width:40%;" class="sign">
            <div style="height:90px;">
                @if($bank && file_exists($signaturePath))<img src="{{ $signaturePath }}" alt="Authorized signature" style="height:88px; width:auto; max-width:230px;">@endif
            </div>
            <div class="sign-line">Authorized signatory</div>
            <div class="sign-sub">For {{ $companySetting->company_name }}</div>
        </td>
    </tr>
</table>

<div class="thanks">Thank you for your business.</div>
</div>

</body>
</html>
