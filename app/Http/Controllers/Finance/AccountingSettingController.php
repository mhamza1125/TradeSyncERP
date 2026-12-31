<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\UpdateAccountingSettingsRequest;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\VoucherCleanup;

class AccountingSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:accounting-settings.edit');
    }

    public function edit(AccountingSettings $settings, VoucherCleanup $cleanup)
    {
        $accounts = LedgerAccount::query()->postable()->whereDoesntHave('cashBankAccount')->orderBy('code')->get();
        $chosen = collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($label, $purpose) => $settings->account($purpose)->id);

        return view('finance.accounting-settings.edit', compact('settings', 'accounts', 'chosen') + ['cleanupUntil' => $cleanup->until()]);
    }

    public function update(UpdateAccountingSettingsRequest $request, AccountingSettings $settings, FiscalCalendarService $calendar, VoucherCleanup $cleanup)
    {
        $data = $request->validated();
        if ($request->has('approval')) {
            foreach (array_keys(AccountingSettings::APPROVALS) as $kind) {
                $settings->set("approval.{$kind}", $request->boolean("approval.{$kind}") ? '1' : '0');
            }
        }
        if ($request->has('require_second_approver')) {
            $settings->set('require_second_approver', $request->boolean('require_second_approver') ? '1' : '0');
        }
        if ($request->has('voucher_cleanup') && $request->user()->hasRole('Admin') && $request->boolean('voucher_cleanup') !== ($cleanup->until() !== null)) {
            $settings->set('voucher_cleanup_until', $request->boolean('voucher_cleanup') ? date('Y-m-d', strtotime($settings->today().' +'.VoucherCleanup::DAYS.' days')) : '');
        }
        $calendar->changeStartMonth((int) $data['year_start_month']);
        $settings->set('timezone', $data['timezone']);
        foreach ($data['map'] as $purpose => $id) {
            if ($settings->account($purpose)->id !== (int) $id) {
                $settings->set("map.{$purpose}", (string) $id);
            }
        }

        return redirect()->route('accounting-settings.edit')->with('success', 'Accounting settings saved.');
    }
}
