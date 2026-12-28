@php
    $id = 'field-'.str_replace('.', '-', $name);
    $error = $errors->first(str_replace(['[', ']'], ['.', ''], $name)) ?: $errors->first("{$name}.*");
@endphp
@if ($field->type === 'translated')
    @foreach (['de' => 'Deutsch', 'en' => 'Englisch'] as $locale => $language)
        @php
            $input = clone $field;
            $input->type = $field->options['long'] ? 'textarea' : 'text';
            $input->isRequired = $field->isRequired && $locale === 'en';
            $placeholder = $locale === 'de' && $model->exists && empty($value['de']) ? $model->translation($field->name, 'de') : null;
        @endphp
        <div class="field @if ($field->options['long']) field-wide @endif">
            <label for="{{ $id }}-{{ $locale }}" @class(['required' => $input->isRequired])>{{ $field->label }} ({{ $language }})</label>
            @include('admin.input', ['field' => $input, 'id' => "{$id}-{$locale}", 'name' => "{$name}[{$locale}]", 'value' => (string) ($value[$locale] ?? '')])
            @if ($placeholder)
                <small>Leer = mitgelieferte Übersetzung „{{ $placeholder }}“</small>
            @endif
            @error("{$name}.{$locale}") <small class="error">{{ $message }}</small> @enderror
        </div>
    @endforeach
@elseif ($field->type === 'quantities')
    <fieldset class="field field-wide">
        <legend>{{ $field->label }}</legend>
        @if ($error) <small class="error">{{ $error }}</small> @endif
        <div class="quantities">
            @foreach (App\Admin\Sections::get($field->section)->choices() as $key => $label)
                <div class="quantity">
                    <label for="{{ $id }}-{{ $key }}">{{ $label }}</label>
                    <input type="number" min="0" step="1" class="form-control" id="{{ $id }}-{{ $key }}" name="{{ $name }}[{{ $key }}][quantity]"
                           value="{{ $value[$key]['quantity'] ?? '' }}" placeholder="0">
                    @if ($field->options['research'])
                        <label class="check">
                            <input type="hidden" name="{{ $name }}[{{ $key }}][is_researched]" value="0">
                            <input type="checkbox" name="{{ $name }}[{{ $key }}][is_researched]" value="1" @checked(($value[$key]['is_researched'] ?? '0') === '1')>
                            erforscht
                        </label>
                    @endif
                </div>
            @endforeach
        </div>
    </fieldset>
@else
    <div @class(['field', 'field-wide' => $field->type === 'textarea', 'field-check' => $field->type === 'bool'])>
        <label for="{{ $id }}" @class(['required' => $field->isRequired && $field->type !== 'bool' && ! $isDisabled])>{{ $field->label }}</label>
        @include('admin.input', ['value' => (string) $value])
        @if ($field->help) <small>{{ $field->help }}</small> @endif
        @if ($error) <small class="error">{{ $error }}</small> @endif
    </div>
@endif
