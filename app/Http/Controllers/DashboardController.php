<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerOrder;
use App\Models\Inspection;
use App\Models\Movement;
use App\Models\Sample;
use App\Models\SampleMovement;
use App\Models\User;
use App\Services\Accounting\AccountingSettings;
use App\Services\Reports\DashboardFigures;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke(DashboardFigures $figures, AccountingSettings $settings)
    {
        $today = $settings->today();
        $month = substr($today, 0, 8).'01';

        // Each figure is worked out only for someone allowed to open the screen it comes from;
        // the view shows a block only when its figure is there (null = not allowed).
        $user = auth()->user();
        $can = fn (string $permission) => $user->can($permission);

        $totalCustomers = $can('customers.index') ? Customer::where('status', true)->count() : null;

        $activeSamples = $overdueSamples = $samplesByStatus = null;
        if ($can('samples.index')) {
            $activeSamples = Sample::whereNotIn('status', ['Completed', 'Returned'])->count();
            $overdueSamples = Sample::whereNotIn('status', ['Completed', 'Returned'])
                ->whereRaw('DATE_ADD(receive_date, INTERVAL alert_days DAY) < CURDATE()')
                ->count();
            $samplesByStatus = Sample::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        }

        $pendingOrders = $can('customer-orders.index') ? CustomerOrder::whereIn('status', ['Draft', 'Confirmed', 'Processing'])->count() : null;
        $recentOrders = $can('customer-orders.index') ? CustomerOrder::with('customer')->latest('order_date')->limit(5)->get() : null;

        $pendingInspections = $can('inspections.index') ? Inspection::where('overall_status', 'Pending')->count() : null;

        // Both systems: legacy sample_movements and the grouped movements in use today (audit F-16).
        $overdueMovements = null;
        if ($can('sample-movements.index')) {
            $overdue = fn ($q) => $q->whereIn('status', ['Issued', 'Overdue'])
                ->whereNotNull('expected_return_date')
                ->whereNull('actual_return_date')
                ->where('expected_return_date', '<', now()->toDateString())
                ->count();
            $overdueMovements = $overdue(SampleMovement::query()) + $overdue(Movement::query());
        }

        $totalInvoiced = $totalReceivable = $overdueInvoices = $invoicesThisMonth = null;
        if ($can('customer-invoices.index')) {
            // From the journals, per currency: different currencies are never added together (F-16).
            $totalInvoiced = $figures->invoiced();
            $totalReceivable = $figures->receivable();
            $overdueInvoices = CustomerInvoice::overdue()->count();
            $invoicesThisMonth = CustomerInvoice::where('doc_status', 'Posted')->whereBetween('invoice_date', [$month, $today])->count();
        }
        $paymentsThisMonth = $can('customer-payments.index') ? $figures->received($month, $today) : null;
        // Spending comes from the journals (every expense account), so it follows the reports permission.
        $expensesThisMonth = $can('finance-reports.index') ? $figures->expenses($month, $today) : null;

        $recentActivity = $can('activities.view') ? Activity::with('causer')->latest()->limit(5)->get() : null;

        // Who else is signed in: only for administrators (it shows other people's names and emails).
        $loggedInUsers = null;
        if ($user->hasRole('Admin')) {
            $activeSessions = DB::table('sessions')
                ->whereNotNull('user_id')
                ->where('last_activity', '>=', now()->subMinutes(30)->timestamp)
                ->get()
                ->groupBy('user_id');
            $loggedInUsers = User::whereIn('id', $activeSessions->keys())->get()
                ->map(function ($u) use ($activeSessions) {
                    $sessions = $activeSessions->get($u->id, collect());
                    $u->last_activity_ts = $sessions->max('last_activity');
                    $u->session_count = $sessions->count();

                    return $u;
                })
                ->sortByDesc('last_activity_ts');
        }

        return view('dashboard', compact(
            'totalCustomers',
            'activeSamples',
            'overdueSamples',
            'pendingOrders',
            'pendingInspections',
            'overdueMovements',
            'totalInvoiced',
            'totalReceivable',
            'overdueInvoices',
            'invoicesThisMonth',
            'paymentsThisMonth',
            'expensesThisMonth',
            'samplesByStatus',
            'recentOrders',
            'recentActivity',
            'loggedInUsers'
        ));
    }
}
