<!DOCTYPE html>
<html lang="en">
<head>
<title>Expense — #{{ $expense->id }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Expense Voucher</div>
                <div class="db-sub">{{ $expense->expenseHead->expense_name ?? '—' }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">#{{ $expense->id }}</div>
                <div class="db-date">{{ \Carbon\Carbon::parse($expense->expense_date)->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Description / Remarks'], 'items' => [
    'Expense date' => \Carbon\Carbon::parse($expense->expense_date)->format('d M Y'),
    'Account' => $expense->account?->account_name ?? '—',
    'Amount' => number_format($expense->amount, 2).' PKR',
    'Recorded by' => $expense->transaction?->creator?->name ?? ($expense->transaction ? '—' : null),
    'Transaction' => $expense->transaction
        ? '#'.$expense->transaction->id.' · '.\Carbon\Carbon::parse($expense->transaction->transaction_date)->format('d M Y')
        : 'No transaction linked',
    'Description / Remarks' => $expense->description,
]])

</body>
</html>
