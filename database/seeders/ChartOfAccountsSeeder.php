<?php

namespace Database\Seeders;

use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\FiscalCalendarService;
use Illuminate\Database\Seeder;

/** Chart of accounts and the current financial year. Create-only: safe to run again. */
class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        app(ChartOfAccountsService::class)->seed();
        app(FiscalCalendarService::class)->ensureYearFor(app(AccountingSettings::class)->today());
    }
}
