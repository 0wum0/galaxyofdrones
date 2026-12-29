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
            @if (App\Admin\Menu::isOwner() && (App\Support\Universe::isSeason() || App\Models\Season::running()))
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
            <input class="form-control admin-search" type="search" placeholder="Menü durchsuchen" aria-label="Menü durchsuchen" data-nav-search>
            @foreach (App\Admin\Menu::groups() as $title => $group)
                <details @if ($group['is_active'] || $loop->index < 2) open @endif>
                    <summary>
                        <i class="fas {{ $group['icon'] }}"></i> {{ $title }}
                        @if ($group['count']) <span class="count">{{ $group['count'] }}<span class="sr-only"> offen</span></span> @endif
                    </summary>
                    <ul>
                        @foreach ($group['links'] as $link)
                            <li>
                                <a href="{{ $link['url'] }}" @if ($link['is_active']) class="active" aria-current="page" @endif>
                                    <i class="fas {{ $link['icon'] }}"></i> {{ $link['title'] }}
                                    @if ($link['count']) <span class="count">{{ $link['count'] }}<span class="sr-only"> offen</span></span> @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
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
