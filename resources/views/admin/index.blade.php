@extends('admin.layout')

@section('subtitle', $section->title)

@php
    $format = function ($value) {
        return match (true) {
            $value === null || $value === '' => '–',
            $value instanceof DateTimeInterface => Carbon\Carbon::instance($value)->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
            is_bool($value) => $value ? 'Ja' : 'Nein',
            is_int($value) => number_format($value, 0, ',', '.'),
            is_float($value) => str_replace('.', ',', (string) $value),
            default => (string) $value,
        };
    };
@endphp

@section('content')
    @include('admin.hero', ['title' => $section->title, 'image' => App\Admin\Menu::image($section->key), 'text' => $section->help])
    <div class="title">
        @if ($section->canCreate)
            <a class="btn btn-success" href="{{ route('admin_create', [$section->key] + array_filter(request()->only($section->filters), 'is_string')) }}">
                <i class="fas fa-plus"></i> Neu anlegen
            </a>
        @endif
    </div>

    <form class="filters" method="get">
        @if ($section->search || $section->isSmall)
            <label>Suche
                <input class="form-control" type="search" name="q" value="{{ $search }}" placeholder="Name oder Nummer">
            </label>
        @endif
        @foreach ($section->filters as $name)
            @php($field = $section->field($name))
            <div>
                <label for="filter-{{ $name }}">{{ $field->label }}</label>
                @include('admin.input', [
                    'field' => $field, 'id' => "filter-{$name}", 'name' => $name, 'isFilter' => true,
                    'value' => is_string(request($name)) ? request($name) : '',
                ])
            </div>
        @endforeach
        @if ($section->search || $section->isSmall || $section->filters)
            <div class="filters-buttons">
                <button class="btn btn-primary">Anzeigen</button>
                @if (request()->query())
                    <a class="btn btn-link" href="{{ route('admin_index', $section->key) }}">Zurücksetzen</a>
                @endif
            </div>
        @endif
    </form>

    <div class="panel scroll">
        <table class="list">
            <thead>
                <tr>
                    <th class="number">Nr.</th>
                    @foreach ($section->columns as $title => $column)
                        <th>
                            @if (is_string($column))
                                <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'richtung' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">
                                    {{ $title }}
                                    @if ($sort === $column)
                                        <i class="fas {{ $direction === 'asc' ? 'fa-caret-up' : 'fa-caret-down' }}"></i>
                                    @endif
                                </a>
                            @else
                                {{ $title }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td class="number"><a href="{{ route('admin_edit', [$section->key, $item->getKey()]) }}">{{ $item->getKey() }}</a></td>
                        @foreach ($section->columns as $column)
                            <td>
                                @php($text = $format(is_string($column) ? $item->{$column} : $column($item)))
                                @if ($loop->first)
                                    <a href="{{ route('admin_edit', [$section->key, $item->getKey()]) }}">{{ $text }}</a>
                                @else
                                    {{ $text }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section->columns) + 1 }}" class="empty">Keine Einträge gefunden.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pager">
        <span class="muted">{{ number_format($items->total(), 0, ',', '.') }} {{ $items->total() === 1 ? 'Eintrag' : 'Einträge' }}</span>
        @if ($items->hasPages())
            @if ($items->previousPageUrl())
                <a class="btn btn-sm btn-outline-primary" href="{{ $items->previousPageUrl() }}">Zurück</a>
            @endif
            <span>Seite {{ $items->currentPage() }} von {{ number_format($items->lastPage(), 0, ',', '.') }}</span>
            @if ($items->hasMorePages())
                <a class="btn btn-sm btn-outline-primary" href="{{ $items->nextPageUrl() }}">Weiter</a>
            @endif
        @endif
    </div>
@endsection
