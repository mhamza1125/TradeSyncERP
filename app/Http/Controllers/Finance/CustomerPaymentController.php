<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class CustomerPaymentController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:customer-payments.index')->only(['index', 'show', 'exportPdf', 'exportListPdf']);
    }

    public function index(Request $request)
    {
        $payments = CustomerPayment::with(['customer', 'account'])
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->from_date, fn ($q) => $q->where('payment_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('payment_date', '<=', $request->to_date))
            ->latest('payment_date')
            ->paginate(20)
            ->withQueryString();

        $customers = Customer::where('status', true)->orderBy('customer_name')->get();

        return view('finance.customer-payments.index', compact('payments', 'customers'));
    }

    public function show(CustomerPayment $customerPayment)
    {
        $customerPayment->load(['customer', 'account', 'transaction.debitAccount', 'transaction.creditAccount']);

        return view('finance.customer-payments.show', compact('customerPayment'));
    }

    public function exportListPdf(Request $request)
    {
        $payments = CustomerPayment::with(['customer', 'account'])
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->from_date, fn ($q) => $q->where('payment_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('payment_date', '<=', $request->to_date))
            ->latest('payment_date')
            ->get();

        $pdf = Pdf::loadView('exports.customer-payments-list-pdf', compact('payments'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('CustomerPayments-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportPdf(CustomerPayment $customerPayment)
    {
        $customerPayment->load(['customer', 'account']);

        $pdf = Pdf::loadView('exports.customer-payment-pdf', ['payment' => $customerPayment])
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("PaymentReceipt-{$customerPayment->id}.pdf");
    }
}
