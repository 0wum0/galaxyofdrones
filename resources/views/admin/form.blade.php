@extends('admin.layout')

@php
    $isNew = ! $model->exists;
    $name = $isNew ? "{$section->singular} anlegen" : $section->label($model);
    $canSave = $isNew || $section->canEdit;
@endphp

@section('subtitle', $name)

@section('content')
    <p class="breadcrumb"><a href="{{ route('admin_index', $section->key) }}"><i class="fas fa-arrow-left"></i> {{ $section->title }}</a></p>
    @include('admin.hero', ['title' => $name, 'image' => App\Admin\Menu::image($section->key)])
    <div class="title">
        @if (! $isNew && $section->canFinish)
            <form method="post" action="{{ route('admin_finish', [$section->key, $model->getKey()]) }}">
                @csrf
                <button class="btn btn-primary"><i class="fas fa-check-double"></i> Jetzt abschließen</button>
            </form>
        @endif
    </div>
    @if ($section->help && $canSave)
        <p class="muted">{{ $section->help }}</p>
    @endif

    <form class="panel" method="post" data-form
          action="{{ $isNew ? route('admin_store', $section->key) : route('admin_update', [$section->key, $model->getKey()]) }}">
        @csrf
        @if (! $isNew)
            @method('put')
            <input type="hidden" name="_original" value="{{ old('_original', json_encode($values)) }}">
        @endif
        <div class="fields">
            @foreach ($section->fields as $field)
                @if (array_key_exists($field->name, $values))
                    @php($isDisabled = ! $canSave || $field->isLocked($model))
                    @include('admin.field', [
                        'field' => $field,
                        'name' => $field->name,
                        'value' => $isDisabled ? $values[$field->name] : old($field->name, $errors->any() && $field->type !== 'password' ? '' : $values[$field->name]),
                        'isDisabled' => $isDisabled,
                    ])
                @endif
            @endforeach
        </div>
        @if ($canSave)
            <div class="buttons">
                <button class="btn btn-success"><i class="fas fa-save"></i> {{ $isNew ? 'Anlegen' : 'Speichern' }}</button>
                <a class="btn btn-link" href="{{ route('admin_index', $section->key) }}">Abbrechen</a>
            </div>
        @endif
    </form>

    @if (! $isNew && $section->related)
        <section class="panel">
            <h2>Gehört dazu</h2>
            <ul class="related">
                @foreach ($section->related as $title => [$key, $foreignKey])
                    <li>
                        <a href="{{ route('admin_index', [$key, $foreignKey => $model->getKey()]) }}">
                            <i class="fas {{ App\Admin\Sections::get($key)->icon }}"></i> {{ $title }}
                            <span>{{ number_format(App\Admin\Sections::get($key)->query()->where($foreignKey, $model->getKey())->count(), 0, ',', '.') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! $isNew && $section->canDelete)
        <form class="delete" method="post" action="{{ route('admin_destroy', [$section->key, $model->getKey()]) }}"
              data-confirm="„{{ $name }}“ wirklich endgültig löschen?">
            @csrf
            @method('delete')
            <button class="btn btn-outline-danger"><i class="fas fa-trash"></i> Löschen</button>
        </form>
    @endif
@endsection
