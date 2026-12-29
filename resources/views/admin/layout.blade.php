@extends('layouts.base')

@section('title')
    @yield('subtitle') – Administration
@endsection

@section('head')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
@endsection

@push('stylesheets')
    <link href="{{ mix('css/admin.css') }}" rel="stylesheet">
@endpush

@push('javascripts')
    <script src="{{ mix('js/admin.js') }}"></script>
@endpush

@section('body')
    <div class="admin">
        <header class="admin-header">
            <button type="button" class="admin-toggle" aria-expanded="false" aria-controls="admin-nav" data-toggle-nav>
                <i class="fas fa-bars"></i>
                <span class="sr-only">Menü</span>
            </button>
            <a class="admin-brand" href="{{ route('admin') }}">{{ setting('title') }}</a>
            @if (App\Support\Universe::isSeason() || App\Models\Season::running())
                <form class="admin-universe" method="POST" action="{{ route('admin_universe') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-exchange-alt"></i> {{ request()->cookies->get(App\Support\Universe::ADMIN_COOKIE) === App\Support\Universe::SEASON ? 'Zum Hauptspiel' : 'Saison verwalten' }}
                    </button>
                </form>
            @endif
            <a class="btn btn-sm btn-outline-primary" href="{{ route('home') }}">
                <i class="fas fa-gamepad"></i> Zum Spiel
            </a>
        </header>
        <nav class="admin-nav" id="admin-nav" aria-label="Administration">
            @php
                $links = [
                    ['admin', 'fa-tachometer-alt', 'Übersicht'],
                    ['admin_statistics', 'fa-chart-line', 'Auswertung'],
                    ['admin_settings', 'fa-cog', 'Einstellungen'],
                    ['admin_reports', 'fa-flag', 'Meldungen', App\Support\Universe::inMain(fn () => App\Models\Report::whereNull('closed_at')->count())],
                    ['admin_team', 'fa-user-shield', 'Team', App\Support\Universe::inMain(fn () => App\Models\Ticket::where('status', 'open')->count())],
                    ['admin_bots', 'fa-robot', 'Bots'],
                    ['admin_backups', 'fa-database', 'Datensicherung'],
                    ['admin_tools', 'fa-tools', 'Werkzeuge'],
                ];
                $current = isset($section) ? $section->key : null;
            @endphp
            <ul>
                @foreach ($links as $link)
                    @php [$name, $icon, $title] = $link; @endphp
                    <li>
                        <a href="{{ route($name) }}" @if (request()->routeIs($name)) class="active" aria-current="page" @endif>
                            <i class="fas {{ $icon }}"></i> {{ $title }}
                            @if ($link[3] ?? 0) <span class="count">{{ $link[3] }}<span class="sr-only"> offen</span></span> @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @foreach (App\Admin\Sections::groups() as $group => $sections)
                <h2>{{ $group }}</h2>
                <ul>
                    @foreach ($sections as $item)
                        <li>
                            <a href="{{ route('admin_index', $item->key) }}" @if ($current === $item->key) class="active" aria-current="page" @endif>
                                <i class="fas {{ $item->icon }}"></i> {{ $item->title }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>
        <main class="admin-main">
            @if ($season = App\Support\Universe::season())
                <p class="notice"><i class="fas fa-hourglass-half"></i> Du verwaltest gerade die Galaxie von Saison {{ $season->number }}. Das Hauptspiel bleibt unverändert.</p>
            @endif
            @if (session('admin_success'))
                <p class="notice notice-success" role="status"><i class="fas fa-check-circle"></i> {{ session('admin_success') }}</p>
            @endif
            @if (session('admin_error'))
                <p class="notice notice-danger" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ session('admin_error') }}</p>
            @endif
            @if ($errors->any())
                <div class="notice notice-danger" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> Das wurde noch nicht gespeichert:
                    <ul>
                        @foreach (array_unique($errors->all()) as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
@endsection
