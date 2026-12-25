<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\SaveAllowanceTypeRequest;
use App\Models\AllowanceType;

class AllowanceTypeController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:allowance-types.index')->only('index');
        $this->middleware('permission:allowance-types.create')->only(['create', 'store']);
        $this->middleware('permission:allowance-types.edit')->only(['edit', 'update']);
        $this->middleware('permission:allowance-types.delete')->only('destroy');
    }

    public function index()
    {
        $allowanceTypes = AllowanceType::withCount('lineAllowances')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('finance.allowance-types.index', compact('allowanceTypes'));
    }

    public function create()
    {
        return view('finance.allowance-types.create');
    }

    public function store(SaveAllowanceTypeRequest $request)
    {
        AllowanceType::create([
            'name' => $request->name,
            'description' => $request->description,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('allowance-types.index')
            ->with('success', 'Allowance type created successfully.');
    }

    public function edit(AllowanceType $allowanceType)
    {
        return view('finance.allowance-types.edit', compact('allowanceType'));
    }

    public function update(SaveAllowanceTypeRequest $request, AllowanceType $allowanceType)
    {
        $allowanceType->update([
            'name' => $request->name,
            'description' => $request->description,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('allowance-types.index')
            ->with('success', 'Allowance type updated successfully.');
    }

    public function destroy(AllowanceType $allowanceType)
    {
        $allowanceType->update(['is_active' => false]);

        return redirect()->route('allowance-types.index')
            ->with('success', 'Allowance type deactivated.');
    }
}
