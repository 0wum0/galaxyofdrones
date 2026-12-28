@php
    $isFilter = $isFilter ?? false;
    $isDisabled = $isDisabled ?? false;
    $isRequired = $field->isRequired && ! $isFilter && ! $isDisabled;
    $attributes = new Illuminate\View\ComponentAttributeBag([
        'id' => $id, 'name' => $name, 'class' => 'form-control', 'required' => $isRequired, 'disabled' => $isDisabled,
    ]);
    $related = $field->type === 'relation' ? App\Admin\Sections::get($field->section) : null;
@endphp
@if ($field->type === 'bool' && ! $isFilter)
    <input type="hidden" name="{{ $name }}" value="0" @disabled($isDisabled)>
    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value === '1') @disabled($isDisabled)>
@elseif (in_array($field->type, ['select', 'bool']) || ($related && $related->isSmall))
    @php($choices = $related ? $related->choices() : ($field->type === 'bool' ? ['1' => 'Ja', '0' => 'Nein'] : $field->choices()))
    <select {{ $attributes }}>
        @if ($isFilter || ! $field->isRequired || $value === '')
            <option value="">{{ $isFilter ? 'Alle' : '–' }}</option>
        @endif
        @foreach ($choices as $key => $choice)
            <option value="{{ $key }}" @selected((string) $key === $value)>{{ $choice }}</option>
        @endforeach
    </select>
@elseif ($field->type === 'relation')
    {{-- The list is too long for a select, so it is searched. --}}
    <div class="picker" data-picker="{{ route('admin_search', $field->section) }}">
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" @disabled($isDisabled)>
        <input type="text" id="{{ $id }}" class="form-control" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list"
               value="{{ $value === '' ? '' : ($related->labelById($value) ?: "Nr. {$value}") }}" placeholder="{{ $isFilter ? 'Alle' : 'Name oder Nummer eingeben' }}"
               @required($isRequired) @disabled($isDisabled)>
        <ul class="picker-list" role="listbox" hidden></ul>
    </div>
@elseif ($field->type === 'textarea')
    <textarea {{ $attributes }} rows="{{ max(3, min(12, substr_count($value, "\n") + 2)) }}">{{ $value }}</textarea>
@elseif ($field->type === 'int')
    <input type="number" step="1" {{ $attributes }} value="{{ $value }}">
@elseif ($field->type === 'decimal')
    <input type="number" step="any" {{ $attributes }} value="{{ $value }}">
@elseif ($field->type === 'datetime')
    <input type="datetime-local" step="1" {{ $attributes }} value="{{ $value }}">
@elseif ($field->type === 'password')
    <input type="password" {{ $attributes }} autocomplete="new-password">
@else
    <input type="text" {{ $attributes }} value="{{ $value }}">
@endif
