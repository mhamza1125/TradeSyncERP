<?php

namespace App\Services\Accounting;

use App\Models\User;

/**
 * Names of customers, suppliers and employees on journal and voucher lines. On payroll accounts the name would
 * reveal what a person earns, so employees are shown as "Employee" to users without salary-figures.view.
 */
class PartyNames
{
    /**
     * @param  iterable<object{party_type: ?string, party_id: ?int}>  $lines
     * @return array<string, string> "customer:5" => name
     */
    public function forLines(iterable $lines, ?User $viewer = null): array
    {
        $ids = [];
        // Loans, advances and salaries payable are the accounts kept per employee.
        $mask = collect($lines)->contains(fn ($l) => $l->ledgerAccount?->party_type === 'employee');
        foreach ($lines as $line) {
            if ($line->party_type) {
                $ids[$line->party_type][$line->party_id] = true;
            }
        }
        $names = [];
        foreach ($ids as $type => $set) {
            foreach ($this->names($type, array_keys($set), $mask, $viewer) as $id => $name) {
                $names["{$type}:{$id}"] = $name;
            }
        }

        return $names;
    }

    /** @return array<int, string> */
    public function names(string $type, array $ids, bool $payroll = false, ?User $viewer = null): array
    {
        if ($type === 'employee' && $payroll && ! ($viewer ?? auth()->user())?->can('salary-figures.view')) {
            return array_fill_keys($ids, 'Employee');
        }
        $class = JournalDraft::PARTIES[$type];

        return $class::query()->withTrashed()->findMany($ids)
            ->mapWithKeys(fn ($p) => [$p->id => $type === 'customer' ? $p->display_name : ($type === 'supplier' ? $p->name : $p->employee_name)])->all();
    }
}
