{{-- Reusable employee form partial --}}
<div class="row">
    {{-- Personal Information --}}
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header"><h5 class="card-title">Personal Information</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 col-lg-4 mb-3">
                        <label class="form-label">Employee Name <span class="text-danger">*</span></label>
                        <input type="text" name="employee_name" class="form-control @error('employee_name') is-invalid @enderror"
                               placeholder="Full name" value="{{ old('employee_name', $employee->employee_name ?? '') }}">
                        @error('employee_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-4 mb-3">
                        <label class="form-label">Father Name</label>
                        <input type="text" name="father_name" class="form-control @error('father_name') is-invalid @enderror"
                               value="{{ old('father_name', $employee->father_name ?? '') }}">
                        @error('father_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-4 mb-3">
                        <label class="form-label">Phone <span class="text-danger">*</span></label>
                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror"
                               placeholder="+92 300 0000000" value="{{ old('phone', $employee->phone ?? '') }}">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">NIC</label>
                        <input type="text" name="nic" class="form-control @error('nic') is-invalid @enderror"
                               placeholder="35202-1234567-1" value="{{ old('nic', $employee->nic ?? '') }}">
                        @error('nic')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Date of Birth</label>
                        <input type="date" name="dob" class="form-control @error('dob') is-invalid @enderror"
                               value="{{ old('dob', isset($employee) && $employee->dob ? $employee->dob->toDateString() : '') }}">
                        @error('dob')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Gender</label>
                        <select name="gender" class="form-select @error('gender') is-invalid @enderror">
                            <option value="">— Select —</option>
                            @foreach(['Male','Female','Other'] as $g)
                            <option value="{{ $g }}" @selected(old('gender', $employee->gender ?? '') === $g)>{{ $g }}</option>
                            @endforeach
                        </select>
                        @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Marital Status</label>
                        <select name="marital_status" class="form-select @error('marital_status') is-invalid @enderror">
                            <option value="">— Select —</option>
                            @foreach(['Single','Married','Divorced','Widowed'] as $ms)
                            <option value="{{ $ms }}" @selected(old('marital_status', $employee->marital_status ?? '') === $ms)>{{ $ms }}</option>
                            @endforeach
                        </select>
                        @error('marital_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Emergency Contact</label>
                        <input type="text" name="emergency_contact" class="form-control @error('emergency_contact') is-invalid @enderror"
                               placeholder="+92 300 0000000" value="{{ old('emergency_contact', $employee->emergency_contact ?? '') }}">
                        @error('emergency_contact')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control @error('city') is-invalid @enderror"
                               value="{{ old('city', $employee->city ?? '') }}">
                        @error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Country</label>
                        <input type="text" name="country" class="form-control @error('country') is-invalid @enderror"
                               value="{{ old('country', $employee->country ?? '') }}">
                        @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Postal Code</label>
                        <input type="text" name="postal_code" class="form-control @error('postal_code') is-invalid @enderror"
                               value="{{ old('postal_code', $employee->postal_code ?? '') }}">
                        @error('postal_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" rows="2" class="form-control @error('address') is-invalid @enderror">{{ old('address', $employee->address ?? '') }}</textarea>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Employment Details --}}
        <div class="card mb-4">
            <div class="card-header"><h5 class="card-title">Employment Details <x-ts.help text="The salary is entered on the employee's own page, with the date it starts." /></h5></div>
            <div class="card-body">
                <div class="row">
                    <x-ts.field name="department_id" label="Department" type="select" :options="$departments" empty="— Select —" :value="$employee->department_id ?? null" col="col-md-6 col-lg-4" />
                    <x-ts.field name="designation_id" label="Designation" type="select" :options="$designations" empty="— Select —" :value="$employee->designation_id ?? null" col="col-md-6 col-lg-4" />
                    <div class="col-md-6 col-lg-4 mb-3">
                        <label class="form-label">Employee Type</label>
                        <select name="employee_type" class="form-select @error('employee_type') is-invalid @enderror">
                            <option value="">— Select —</option>
                            @foreach(\App\Models\Employee::TYPES as $type)
                            <option value="{{ $type }}" @selected(old('employee_type', $employee->employee_type ?? '') === $type)>{{ ucfirst(strtolower($type)) }}</option>
                            @endforeach
                        </select>
                        @error('employee_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 col-lg-4 mb-3">
                        <label class="form-label">Joining Date</label>
                        <input type="date" name="joining_date" class="form-control @error('joining_date') is-invalid @enderror"
                               value="{{ old('joining_date', isset($employee) && $employee->joining_date ? $employee->joining_date->toDateString() : '') }}">
                        @error('joining_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <x-ts.field name="leaving_date" label="Leaving date" type="date" :value="$employee->leaving_date ?? null" col="col-md-6 col-lg-4" help="The last day at work. Payroll pays up to this day." />
                    <x-ts.field name="attendance_code" label="Attendance machine number" :value="$employee->attendance_code ?? null" maxlength="30" col="col-md-6 col-lg-4" help="The number of this person on the attendance machine, without leading zeros." />
                    <div class="col-12 mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" rows="2" class="form-control @error('remarks') is-invalid @enderror"
                                  placeholder="Optional notes…">{{ old('remarks', $employee->remarks ?? '') }}</textarea>
                        @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><h5 class="card-title">Settings</h5></div>
            <div class="card-body">
                <div class="mb-4">
                    <label class="form-label">Employment Status</label>
                    <select name="status" class="form-select @error('status') is-invalid @enderror">
                        <option value="1" @selected(old('status', $employee->status ?? 1) == 1)>Active</option>
                        <option value="0" @selected(old('status', $employee->status ?? 1) == 0)>Inactive</option>
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>
</div>

