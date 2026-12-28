@php
    $companySetting = $companySetting ?? \App\Models\CompanySetting::current();

    $addressLine = trim(collect([
        $companySetting->address,
        $companySetting->city,
        $companySetting->country,
    ])->filter()->implode(', '));

    $contactLine = collect([
        $companySetting->phone,
        $companySetting->email,
        $companySetting->website,
    ])->filter()->map(fn ($v) => e($v))->implode(' &nbsp;|&nbsp; ');

    $printedAt = now(app(\App\Services\Accounting\AccountingSettings::class)->get('timezone'))->format('d M Y, H:i');
    $printedBy = auth()->user()?->name;
@endphp
{{-- Every page: when and by whom it was printed (left), the company (centre), and
     "Page N of M" (right; drawn by PdfPageNumberService into the empty cell). --}}
<div class="pdf-footer">
    <table>
        <tr>
            <td class="pf-side">Printed {{ $printedAt }}@if($printedBy)<br>by {{ $printedBy }}@endif</td>
            <td class="pf-center">
                @if($addressLine)<div class="pf-address">{{ $addressLine }}</div>@endif
                {{-- Raw on purpose: each value is e()-escaped above; only the &nbsp;|&nbsp; separator is markup. --}}
                @if($contactLine)<div class="pf-contact">{!! $contactLine !!}</div>@endif
            </td>
            <td class="pf-side"></td>
        </tr>
    </table>
</div>
