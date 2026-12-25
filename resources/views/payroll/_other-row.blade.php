<tr>
    <td><input name="others[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" class="form-control" maxlength="150" aria-label="What for"></td>
    <td><input type="number" step="0.01" min="0" name="others[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" class="form-control text-end" aria-label="Amount"></td>
    <td><input name="others[{{ $i }}][reason]" value="{{ $row['reason'] ?? '' }}" class="form-control" maxlength="500" aria-label="Note"></td>
    <td class="text-end"><button type="button" class="btn btn-sm btn-light-brand" data-remove-row aria-label="Remove this deduction">×</button></td>
</tr>
