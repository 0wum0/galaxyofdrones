@extends('admin.layout')

@section('subtitle', 'Einstellungen')

@section('content')
    <h1>Einstellungen</h1>

    <form class="panel" method="post" action="{{ route('admin_settings_texts') }}">
        @csrf
        <h2>Texte</h2>
        <div class="fields">
            @foreach (App\Http\Controllers\Admin\SettingController::SETTINGS as $key => $label)
                @foreach (['de' => 'Deutsch', 'en' => 'Englisch'] as $locale => $language)
                    <div class="field">
                        <label for="{{ $key }}-{{ $locale }}" @class(['required' => $key === 'title' && $locale === 'en'])>{{ $label }} ({{ $language }})</label>
                        <input class="form-control" id="{{ $key }}-{{ $locale }}" name="{{ $key }}[{{ $locale }}]"
                               value="{{ old("{$key}.{$locale}", $settings[$key]->value[$locale] ?? '') }}" @required($key === 'title' && $locale === 'en')>
                    </div>
                @endforeach
            @endforeach
        </div>
        <div class="buttons"><button class="btn btn-success"><i class="fas fa-save"></i> Speichern</button></div>
    </form>

    @foreach ($groups as $key => $group)
        <form class="panel" id="{{ $key }}" method="post" action="{{ route('admin_settings_update', $key) }}">
            @csrf
            <h2>{{ $group['title'] }}</h2>
            @if ($group['note'] ?? null)
                <p class="muted"><i class="fas fa-exclamation-triangle"></i> Letzte Meldung: {{ $group['note'] }}</p>
            @endif
            @if ($key === 'schlachtberichte')
                @include('admin.story-help')
            @endif
            <div class="fields">
                @foreach ($group['fields'] as $field)
                    @php
                        $value = config($field->name);
                        $value = $field->type === 'password' ? '' : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
                        $name = App\Http\Controllers\Admin\SettingController::inputName($field->name);
                    @endphp
                    @include('admin.field', ['value' => $field->type === 'password' ? '' : old($name, $value), 'isDisabled' => false])
                @endforeach
            </div>
            <div class="buttons"><button class="btn btn-success"><i class="fas fa-save"></i> Speichern</button></div>
        </form>

        @if ($key === 'mail')
            <form class="panel" method="post" action="{{ route('admin_settings_mail') }}">
                @csrf
                <h2>Test-E-Mail</h2>
                <p class="muted">Speichere zuerst die Einstellungen oben. Verschickt wird mit den gespeicherten Werten.</p>
                <div class="fields">
                    <div class="field">
                        <label for="to" class="required">Empfänger</label>
                        <input class="form-control" type="email" id="to" name="to" value="{{ old('to', auth()->user()->email) }}" required>
                    </div>
                </div>
                <div class="buttons"><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Test-E-Mail senden</button></div>
            </form>
        @endif
    @endforeach
@endsection
