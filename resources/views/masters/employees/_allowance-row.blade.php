<tr>
    <td><select name="allowances[{{ $i }}][allowance_type_id]" class="form-select" data-native aria-label="Allowance"><option value="">— None —</option>@foreach($allowanceTypes as $id => $name)<option value="{{ $id }}" @selected(($row['allowance_type_id'] ?? '') == $id)>{{ $name }}</option>@endforeach</select></td>
    <td><select name="allowances[{{ $i }}][kind]" class="form-select" data-native aria-label="Kind"><option value="fixed">Fixed amount</option><option value="percent" @selected(($row['kind'] ?? '') === 'percent')>% of basic</option></select></td>
    <td><input type="number" step="0.01" min="0" name="allowances[{{ $i }}][value]" value="{{ $row['value'] ?? '' }}" class="form-control text-end" aria-label="Amount or percentage"></td>
    <td class="text-end"><button type="button" class="btn btn-sm btn-light-brand" data-remove-row aria-label="Remove this allowance">×</button></td>
</tr>
