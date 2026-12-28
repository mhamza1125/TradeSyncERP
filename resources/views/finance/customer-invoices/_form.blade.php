{{-- Fields of a draft invoice. $customerInvoice is null for a new one. --}}
@php
    $inv = $customerInvoice;
    $rows = old('items', $inv?->items->map(fn ($i) => ['is_fixed_charge' => $i->is_fixed_charge, 'supplier_id' => $i->supplier_id, 'inspection_type_id' => $i->inspection_type_id,
        'po_invoice_no' => $i->po_invoice_no, 'item_date' => $i->item_date?->toDateString(), 'amount' => $i->amount])->all() ?: [[]]);
@endphp
<div class="card"><div class="card-body"><div class="row">
    <div class="col-md-5 col-lg-4 mb-3">
        <label class="form-label" for="invoiceCustomer">Customer <span class="text-danger">*</span></label>
        <select name="customer_id" id="invoiceCustomer" class="form-select @error('customer_id') is-invalid @enderror" required>
            <option value="">— Choose —</option>
            @foreach($customers as $customer)
            <option value="{{ $customer->id }}" data-currency="{{ $customer->currency?->currency_code }}" @selected((string) old('customer_id', $inv?->customer_id) === (string) $customer->id)>{{ $customer->display_name }}</option>
            @endforeach
        </select>
        @error('customer_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
    <x-ts.field name="currency_code" id="invoiceCurrency" type="select" label="Currency" :options="$currencies" :value="$inv?->currency_code ?? $base" required col="col-6 col-md-3 col-lg-2" />
    <x-ts.field name="exchange_rate" id="invoiceRate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$inv?->exchange_rate" col="col-6 col-md-4 col-lg-2" :help="$base.' for one unit; not printed.'" />
    <x-ts.field name="invoice_date" type="date" label="Invoice date" :value="$inv?->invoice_date ?? $today" required col="col-6 col-md-3 col-lg-2" />
    <x-ts.field name="due_date" type="date" label="Due date" :value="$inv?->due_date" col="col-6 col-md-3 col-lg-2" />
    <x-ts.field name="bank_id" type="select" label="Bank printed on the invoice" :options="$banks->mapWithKeys(fn ($b) => [$b->id => trim($b->bank_name.' '.$b->account_number)])" empty="— None —" :value="$inv?->bank_id" col="col-md-6 col-lg-4" />
    <x-ts.field name="remarks" type="textarea" label="Remarks" :value="$inv?->remarks" col="col-md-8 col-lg-5" rows="1" />
    <x-ts.field name="is_opening" type="check" label="Opening invoice from before the start date" :value="$inv?->is_opening" col="col-md-4 col-lg-3" />
</div></div></div>

<div class="card">
    <div class="card-header"><h5 class="card-title">Items</h5><button type="button" class="btn btn-sm btn-light-brand" data-add-row="#invoiceItems"><i class="feather-plus me-1"></i>Add item</button></div>
    <div class="card-body p-0">
        @error('items')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
        <div class="table-responsive"><table class="table mb-0" id="invoiceItems" data-lines data-next="{{ count($rows) }}">
            <thead><tr><th>Fixed charge</th><th style="min-width:200px">Factory</th><th style="min-width:180px">Inspection type</th><th style="min-width:150px">PO / invoice no.</th><th>Date</th><th style="min-width:130px" class="text-end">Amount</th><th></th></tr></thead>
            <tbody>@foreach(array_values($rows) as $i => $row) @include('finance.customer-invoices._item', ['i' => $i, 'row' => $row]) @endforeach</tbody>
            <tfoot>
                <tr><td colspan="5" class="text-end">Tax</td><td><input type="number" step="0.01" min="0" name="tax_amount" class="form-control text-end @error('tax_amount') is-invalid @enderror" value="{{ old('tax_amount', $inv?->tax_amount) }}" data-plus aria-label="Tax"></td><td></td></tr>
                <tr><td colspan="5" class="text-end">Discount</td><td><input type="number" step="0.01" min="0" name="discount_amount" class="form-control text-end @error('discount_amount') is-invalid @enderror" value="{{ old('discount_amount', $inv?->discount_amount) }}" data-minus aria-label="Discount">
                    @error('discount_amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</td><td></td></tr>
                <tr class="fw-bold"><td colspan="5" class="text-end">Total</td><td class="text-end" data-sum="[data-plus]" data-sum-minus="[data-minus]">0.00</td><td></td></tr>
            </tfoot>
            <template data-row>@include('finance.customer-invoices._item', ['i' => '__i__', 'row' => []])</template>
        </table></div>
    </div>
</div>
<div class="d-flex gap-2 mb-4">
    <button type="submit" class="btn btn-primary">Save as draft</button>
    <a href="{{ $inv ? route('customer-invoices.show', $inv) : route('customer-invoices.index') }}" class="btn btn-light-brand">Cancel</a>
</div>

@push('scripts')
<script>
(function () {
    var customer = document.getElementById('invoiceCustomer'), currency = document.getElementById('invoiceCurrency'), rate = document.getElementById('invoiceRate');
    function rateNeeded() { var foreign = currency.value !== @json($base); rate.disabled = !foreign; rate.required = foreign; if (!foreign) rate.value = ''; }
    customer.addEventListener('change', function () {
        var code = Array.from(customer.options).find(function (o) { return o.value === customer.value; })?.dataset.currency;
        if (code) { currency.tomselect ? currency.tomselect.setValue(code) : currency.value = code; rateNeeded(); }
    });
    currency.addEventListener('change', rateNeeded);
    rateNeeded();
    // A fixed charge needs only a date and an amount.
    function fixed(box) {
        box.closest('tr').querySelectorAll('[data-detail]').forEach(function (f) {
            f.disabled = box.checked;
            if (f.tomselect) { box.checked ? f.tomselect.disable() : f.tomselect.enable(); }
        });
    }
    var table = document.getElementById('invoiceItems');
    table.addEventListener('change', function (e) { if (e.target.matches('[data-fixed]')) fixed(e.target); });
    window.addEventListener('load', function () { table.querySelectorAll('tbody [data-fixed]').forEach(fixed); });
})();
</script>
@endpush
