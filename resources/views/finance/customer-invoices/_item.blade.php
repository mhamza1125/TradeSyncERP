<tr>
    <td class="text-center"><input type="checkbox" class="form-check-input" name="items[{{ $i }}][is_fixed_charge]" value="1" data-fixed @checked($row['is_fixed_charge'] ?? false) aria-label="Fixed charge"></td>
    <td><select name="items[{{ $i }}][supplier_id]" class="form-select" data-detail aria-label="Factory"><option value="">—</option>
        @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string) ($row['supplier_id'] ?? '') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></td>
    <td><select name="items[{{ $i }}][inspection_type_id]" class="form-select" data-detail aria-label="Inspection type"><option value="">—</option>
        @foreach($inspectionTypes as $t)<option value="{{ $t->id }}" @selected((string) ($row['inspection_type_id'] ?? '') === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></td>
    <td><input type="text" name="items[{{ $i }}][po_invoice_no]" class="form-control" value="{{ $row['po_invoice_no'] ?? '' }}" maxlength="255" data-detail aria-label="PO or invoice number"></td>
    <td><input type="date" name="items[{{ $i }}][item_date]" class="form-control" value="{{ $row['item_date'] ?? '' }}" aria-label="Date"></td>
    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][amount]" class="form-control text-end" value="{{ $row['amount'] ?? '' }}" data-plus required aria-label="Amount">
        @if($errors->has("items.{$i}.amount"))<div class="invalid-feedback d-block">{{ $errors->first("items.{$i}.amount") }}</div>@endif</td>
    <td><button type="button" class="btn btn-sm btn-light" data-remove-row aria-label="Remove item"><i class="feather-trash-2 text-danger"></i></button></td>
</tr>
