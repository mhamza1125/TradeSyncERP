{{-- One labelled form field with its error. type: any input type, "textarea", "select" (options) or "check". --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'options' => null, 'empty' => null, 'required' => false, 'help' => null, 'col' => 'col-md-4', 'id' => null])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $id ??= 'f_'.str_replace('.', '_', $key);
    $current = old($key, $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
    $invalid = $errors->has($key) ? ' is-invalid' : '';
@endphp
<div class="{{ $col }} mb-3">
    @if($type === 'check')
        <div class="form-check mt-md-4 pt-md-2">
            <input type="hidden" name="{{ $name }}" value="0">
            <input type="checkbox" class="form-check-input{{ $invalid }}" id="{{ $id }}" name="{{ $name }}" value="1" @checked($current) {{ $attributes }}>
            <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
        </div>
    @else
        @if($label)<label class="form-label" for="{{ $id }}">{{ $label }}@if($required) <span class="text-danger">*</span>@endif</label>@endif
        @if($type === 'select')
            <select class="form-select{{ $invalid }}" id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes }}>
                @if($empty !== null)<option value="">{{ $empty }}</option>@endif
                @if($options !== null)
                    @foreach($options as $k => $text)
                        <option value="{{ $k }}" @selected((string) $current === (string) $k)>{{ $text }}</option>
                    @endforeach
                @endif
                {{ $slot }}
            </select>
        @elseif($type === 'textarea')
            <textarea class="form-control{{ $invalid }}" id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes->merge(['rows' => 2]) }}>{{ $current }}</textarea>
        @elseif($type === 'file')
            <input type="file" class="form-control{{ $invalid }}" id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes }}>
        @else
            <input type="{{ $type === 'money' ? 'number' : $type }}" class="form-control{{ $invalid }}" id="{{ $id }}" name="{{ $name }}" value="{{ $current }}" @required($required)
                {{ $type === 'money' ? $attributes->merge(['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']) : $attributes }}>
        @endif
    @endif
    @if($help)<small class="text-muted d-block mt-1">{{ $help }}</small>@endif
    @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>
