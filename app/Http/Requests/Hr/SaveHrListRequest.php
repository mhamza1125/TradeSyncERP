<?php

namespace App\Http\Requests\Hr;

use App\Http\Controllers\Hr\HrListController;
use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class SaveHrListRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'hr-settings.edit';
    }

    public function rules(): array
    {
        $list = $this->route('list');
        [, $model, $fields] = HrListController::LISTS[$list];
        $rules = array_map(fn ($f) => $f[2], $fields);
        $unique = $list === 'holidays' ? 'holiday_date' : 'name';
        $rules[$unique][] = Rule::unique((new $model)->getTable(), $unique)->ignore($this->route('id'));
        if ($list !== 'holidays') {
            $rules['is_active'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        // Browsers may send seconds back for a stored time.
        $this->merge(array_map(fn ($t) => substr((string) $t, 0, 5), $this->only(['start_time', 'end_time'])));
    }
}
