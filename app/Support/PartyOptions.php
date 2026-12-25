<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/** Customers, suppliers and employees as one list of "customer:5" => name, for the party box on voucher lines. */
final class PartyOptions
{
    /** @return array<string, Collection<string, string>> group label => options */
    public static function grouped(): array
    {
        return [
            'Customers' => Customer::query()->where('status', true)->orderBy('customer_name')->get()->mapWithKeys(fn ($c) => ["customer:{$c->id}" => $c->display_name]),
            'Suppliers' => Supplier::query()->where('status', true)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ["supplier:{$id}" => $n]),
            'Employees' => Employee::query()->where('status', true)->orderBy('employee_name')->pluck('employee_name', 'id')->mapWithKeys(fn ($n, $id) => ["employee:{$id}" => $n]),
        ];
    }

    /** @return array{0: ?string, 1: ?int} */
    public static function split(?string $value): array
    {
        return preg_match('/^(customer|supplier|employee):(\d+)$/', (string) $value, $m) ? [$m[1], (int) $m[2]] : [null, null];
    }
}
