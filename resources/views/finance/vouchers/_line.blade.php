@php $err = fn (string $f) => $errors->first("lines.{$i}.{$f}"); @endphp
<tr>
    <td><select name="lines[{{ $i }}][ledger_account_id]" class="form-select" aria-label="Account" required>
        <option value="">— Choose —</option>
        @foreach($ledgers as $id => $label)<option value="{{ $id }}" @selected((string) ($line['ledger_account_id'] ?? '') === (string) $id)>{{ $label }}</option>@endforeach
    </select>@if($err('ledger_account_id'))<div class="invalid-feedback d-block">{{ $err('ledger_account_id') }}</div>@endif</td>
    <td><select name="lines[{{ $i }}][party]" class="form-select" aria-label="Related party (reference only)" data-party>
        <option value="">—</option>
        @foreach($parties as $group => $options)<optgroup label="{{ $group }}">
            @foreach($options as $key => $name)<option value="{{ $key }}" @selected(($line['party'] ?? '') === $key)>{{ $name }}</option>@endforeach
        </optgroup>@endforeach
    </select>@if($err('party'))<div class="invalid-feedback d-block">{{ $err('party') }}</div>@endif</td>
    <td><input name="lines[{{ $i }}][description]" class="form-control" maxlength="500" value="{{ $line['description'] ?? '' }}" aria-label="Description"></td>
    @if($journal)
        @if($type === 'OB' && $anyForeign)<td><input type="number" step="0.000001" min="0" name="lines[{{ $i }}][exchange_rate]" class="form-control" value="{{ $line['exchange_rate'] ?? '' }}" aria-label="Exchange rate">@if($err('exchange_rate'))<div class="invalid-feedback d-block">{{ $err('exchange_rate') }}</div>@endif</td>@endif
        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" class="form-control text-end" value="{{ $line['debit'] ?? '' }}" data-debit aria-label="Debit">@if($err('debit'))<div class="invalid-feedback d-block">{{ $err('debit') }}</div>@endif</td>
        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" class="form-control text-end" value="{{ $line['credit'] ?? '' }}" data-credit aria-label="Credit"></td>
    @else
        <td><input type="number" step="0.01" min="0.01" name="lines[{{ $i }}][amount]" class="form-control text-end" value="{{ $line['amount'] ?? '' }}" data-amount aria-label="Amount" required>@if($err('amount'))<div class="invalid-feedback d-block">{{ $err('amount') }}</div>@endif</td>
    @endif
    <td><button type="button" class="btn btn-sm btn-light" data-remove-row aria-label="Remove line"><i class="feather-trash-2 text-danger"></i></button></td>
</tr>
