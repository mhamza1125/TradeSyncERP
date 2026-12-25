<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\StoreMovementRequest;
use App\Http\Requests\Operations\UpdateMovementRequest;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\InspectionRun;
use App\Models\InspectionType;
use App\Models\Movement;
use App\Models\Sample;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class MovementController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:sample-movements.index')->only(['index', 'show', 'exportListPdf', 'exportSinglePdf']);
        $this->middleware('permission:sample-movements.create')->only(['create', 'store']);
        $this->middleware('permission:sample-movements.edit')->only(['edit', 'update']);
        $this->middleware('permission:sample-movements.delete')->only('destroy');
    }

    public function index(Request $request)
    {
        $movements = Movement::with(['items.sample.customer', 'employees', 'inspectionRun.inspection'])
            ->when($request->search, fn ($q) => $q->whereHas('items.sample', fn ($sq) => $sq->where('sample_code', 'like', "%{$request->search}%")
                ->orWhere('product_name', 'like', "%{$request->search}%")
            ))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('operations.movements.standalone_index', compact('movements'));
    }

    public function create(Request $request)
    {
        $samples = Sample::with(['customer', 'variations.color', 'variations.size'])
            ->orderBy('sample_code')
            ->get();

        $employees = Employee::where('status', true)->orderBy('employee_name')->get();
        $suppliers = Supplier::factories()->where('status', true)->orderBy('name')->get();
        $customers = Customer::where('status', true)->orderBy('customer_name')->get();
        $inspectionTypes = InspectionType::where('status', true)->orderBy('name')->get();

        $inspectionRuns = InspectionRun::with('inspection')->latest()->get();

        $preselectedRun = null;
        $preselectedEmployeeIds = [];

        if ($request->inspection_run_id) {
            $preselectedRun = InspectionRun::with([
                'inspection.samples.variations.color',
                'inspection.samples.variations.size',
                'inspection.samples.customer',
                'inspection.inspectors',
            ])->find($request->inspection_run_id);

            if ($preselectedRun) {
                $preselectedEmployeeIds = $preselectedRun->inspection?->inspectors?->pluck('id')->toArray() ?? [];
            }
        }

        // Build samples data for JavaScript (keyed by ID)
        $samplesJson = $samples->keyBy('id')->map(fn ($s) => [
            'code' => $s->sample_code,
            'product' => $s->product_name ?? '',
            'customer' => $s->customer?->customer_name ?? '',
            'variations' => $s->variations->map(fn ($v) => [
                'id' => $v->id,
                'color' => optional($v->color)->name,
                'size' => optional($v->size)->name,
                'qty' => $v->quantity,
            ])->values(),
        ]);

        // Build inspection runs data for JS (employee auto-population)
        $inspectionRunsJson = $inspectionRuns->keyBy('id')->map(fn ($run) => [
            'label' => ($run->inspection->report_number ?? 'Inspection #'.$run->inspection_id)
                             .' — Run #'.($run->run_number ?? $run->id),
            'employeeIds' => $run->inspection?->inspectors?->pluck('id')->toArray() ?? [],
        ]);

        return view('operations.movements.bulk_create', compact(
            'samples', 'employees', 'suppliers', 'customers', 'inspectionRuns', 'inspectionTypes',
            'samplesJson', 'inspectionRunsJson',
            'preselectedRun', 'preselectedEmployeeIds'
        ));
    }

    public function store(StoreMovementRequest $request)
    {
        $data = $request->validated();

        $isEmployeeRecipient = $data['recipient_type'] === 'Employee';

        $movement = Movement::create([
            'inspection_run_id' => $data['inspection_run_id'] ?? null,
            'order_number' => $data['order_number'] ?? null,
            'inspection_type_id' => $data['inspection_type_id'] ?? null,
            'recipient_type' => $data['recipient_type'],
            // Employee recipients are tracked via the employees pivot below, not this FK.
            'recipient_id' => $isEmployeeRecipient ? null : $data['recipient_id'],
            'issue_date' => $data['issue_date'],
            'expected_return_date' => $data['expected_return_date'] ?? null,
            'alert_days' => $data['alert_days'] ?? null,
            'remarks' => $data['remarks'] ?? null,
        ]);

        $movement->employees()->sync($isEmployeeRecipient ? $data['employee_ids'] : []);

        $itemsCreated = 0;
        foreach ($data['items'] as $itemData) {
            $qty = (int) ($itemData['quantity'] ?? 0);
            if ($qty < 1) {
                continue; // skip zero-quantity variations
            }
            $movement->items()->create([
                'sample_id' => $itemData['sample_id'],
                'sample_variation_id' => ! empty($itemData['variation_id']) ? $itemData['variation_id'] : null,
                'quantity' => $qty,
            ]);
            $itemsCreated++;
        }

        if ($itemsCreated === 0) {
            $movement->delete();

            return back()
                ->withErrors(['items' => 'Please enter a quantity greater than zero for at least one variation.'])
                ->withInput();
        }

        Sample::syncStatusFromMovements($movement->items()->pluck('sample_id')->toArray());

        return redirect()->route('movements.index')
            ->with('success', "Movement event recorded ({$itemsCreated} variation line(s)).");
    }

    public function show(Movement $movement)
    {
        $movement->load([
            'items.sample.customer',
            'items.variation.color',
            'items.variation.size',
            'employees',
            'inspectionRun.inspection',
            'inspectionType',
            'attachments',
        ]);

        return view('operations.movements.show', compact('movement'));
    }

    public function edit(Movement $movement)
    {
        $movement->load([
            'items.sample.customer',
            'items.sample.variations.color',
            'items.sample.variations.size',
            'items.variation.color',
            'items.variation.size',
            'employees',
            'inspectionRun.inspection',
        ]);

        $samples = Sample::with(['customer', 'variations.color', 'variations.size'])->orderBy('sample_code')->get();
        $employees = Employee::where('status', true)->orderBy('employee_name')->get();
        $suppliers = Supplier::factories()->where('status', true)->orderBy('name')->get();
        $customers = Customer::where('status', true)->orderBy('customer_name')->get();
        $inspectionTypes = InspectionType::where('status', true)->orderBy('name')->get();
        $inspectionRuns = InspectionRun::with('inspection')->latest()->get();

        // Build same JSON structures as create for the JS
        $samplesJson = $samples->keyBy('id')->map(fn ($s) => [
            'code' => $s->sample_code,
            'product' => $s->product_name ?? '',
            'customer' => $s->customer?->customer_name ?? '',
            'variations' => $s->variations->map(fn ($v) => [
                'id' => $v->id,
                'color' => optional($v->color)->name,
                'size' => optional($v->size)->name,
                'qty' => $v->quantity,
            ])->values(),
        ]);

        $inspectionRunsJson = $inspectionRuns->keyBy('id')->map(fn ($run) => [
            'label' => ($run->inspection->report_number ?? 'Inspection #'.$run->inspection_id)
                             .' — Run #'.($run->run_number ?? $run->id),
            'employeeIds' => $run->inspection?->inspectors?->pluck('id')->toArray() ?? [],
        ]);

        return view('operations.movements.edit', compact(
            'movement', 'samples', 'employees', 'suppliers', 'customers', 'inspectionRuns', 'inspectionTypes',
            'samplesJson', 'inspectionRunsJson'
        ));
    }

    public function update(UpdateMovementRequest $request, Movement $movement)
    {
        $data = $request->validated();

        $isEmployeeRecipient = $data['recipient_type'] === 'Employee';

        $movement->update([
            'inspection_run_id' => $data['inspection_run_id'] ?? null,
            'order_number' => $data['order_number'] ?? null,
            'inspection_type_id' => $data['inspection_type_id'] ?? null,
            'recipient_type' => $data['recipient_type'],
            // Employee recipients are tracked via the employees pivot below, not this FK.
            'recipient_id' => $isEmployeeRecipient ? null : $data['recipient_id'],
            'issue_date' => $data['issue_date'],
            'expected_return_date' => $data['expected_return_date'] ?? null,
            'alert_days' => $data['alert_days'] ?? null,
            'actual_return_date' => $data['actual_return_date'] ?? null,
            'status' => $data['status'],
            'remarks' => $data['remarks'] ?? null,
        ]);

        $movement->employees()->sync($isEmployeeRecipient ? $data['employee_ids'] : []);

        // Capture old sample IDs before replacing
        $oldSampleIds = $movement->items()->pluck('sample_id')->toArray();

        // Replace all items
        $movement->items()->delete();
        $newSampleIds = [];
        $itemsCreated = 0;
        foreach ($data['items'] as $itemData) {
            $qty = (int) ($itemData['quantity'] ?? 0);
            if ($qty < 1) {
                continue;
            }
            $movement->items()->create([
                'sample_id' => $itemData['sample_id'],
                'sample_variation_id' => ! empty($itemData['variation_id']) ? $itemData['variation_id'] : null,
                'quantity' => $qty,
                'actual_return_date' => $itemData['actual_return_date'] ?? null,
                'status' => $itemData['item_status'] ?: null,
                'remarks' => $itemData['item_remarks'] ?? null,
            ]);
            $newSampleIds[] = $itemData['sample_id'];
            $itemsCreated++;
        }

        if ($itemsCreated === 0) {
            return back()
                ->withErrors(['items' => 'Please enter a quantity greater than zero for at least one item.'])
                ->withInput();
        }

        Sample::syncStatusFromMovements(array_merge($oldSampleIds, $newSampleIds));

        return redirect()->route('movements.show', $movement)
            ->with('success', 'Movement updated successfully.');
    }

    public function destroy(Movement $movement)
    {
        $movement->delete();

        return redirect()->route('movements.index')
            ->with('success', 'Movement deleted.');
    }

    public function exportListPdf(Request $request)
    {
        $movements = Movement::with(['items.sample.customer', 'employees', 'inspectionRun.inspection'])
            ->when($request->search, fn ($q) => $q->whereHas('items.sample', fn ($sq) => $sq->where('sample_code', 'like', "%{$request->search}%")
                ->orWhere('product_name', 'like', "%{$request->search}%")
            ))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->get();

        $pdf = Pdf::loadView('exports.movements-list-pdf', compact('movements'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('Movements-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportSinglePdf(Movement $movement)
    {
        $movement->load([
            'items.sample.customer',
            'items.variation.color',
            'items.variation.size',
            'employees',
            'inspectionRun.inspection',
            'inspectionType',
        ]);

        $pdf = Pdf::loadView('exports.movement-pdf', compact('movement'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("Movement-{$movement->id}.pdf");
    }
}
