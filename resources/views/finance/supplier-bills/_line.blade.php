<tr>
    <td><select name="lines[{{ $i }}][ledger_account_id]" class="form-select" required aria-label="Expense account"><option value="">— Choose —</option>
        @foreach($ledgers as $id => $label)<option value="{{ $id }}" @selected((string) ($line['ledger_account_id'] ?? '') === (string) $id)>{{ $label }}</option>@endforeach</select>
        @if($errors->has("lines.{$i}.ledger_account_id"))<div class="invalid-feedback d-block">{{ $errors->first("lines.{$i}.ledger_account_id") }}</div>@endif</td>
    <td><input name="lines[{{ $i }}][description]" class="form-control" maxlength="500" value="{{ $line['description'] ?? '' }}" aria-label="Description"></td>
    <td><input type="number" step="0.01" min="0.01" name="lines[{{ $i }}][amount]" class="form-control text-end" value="{{ $line['amount'] ?? '' }}" data-amount required aria-label="Amount">
        @if($errors->has("lines.{$i}.amount"))<div class="invalid-feedback d-block">{{ $errors->first("lines.{$i}.amount") }}</div>@endif</td>
    <td><button type="button" class="btn btn-sm btn-light" data-remove-row aria-label="Remove line"><i class="feather-trash-2 text-danger"></i></button></td>
</tr>
