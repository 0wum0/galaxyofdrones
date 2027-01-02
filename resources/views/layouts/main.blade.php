@extends('layouts.base')

@php
    $title = setting('title');
    // The sections are escaped already.
    $description = trim($__env->yieldContent('description'));
    $description = $description ? new Illuminate\Support\HtmlString($description) : setting('description');
    $canonical = trim($__env->yieldContent('canonical'));
    $google = (string) config('game.seo.google');
    $author = setting('author');
@endphp

@section('title')
    @hasSection('subtitle')
        @yield('subtitle') -
    @endif
    {{ $title }}
@endsection

@section('head')
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($canonical)
        <link rel="canonical" href="{{ $canonical }}{{ request()->has('lang') ? '?lang='.app()->getLocale() : '' }}">
        <link rel="alternate" hreflang="x-default" href="{{ $canonical }}">
        @foreach (App\Support\Language::names() as $locale => $name)
            <link rel="alternate" hreflang="{{ $locale }}" href="{{ $canonical }}?lang={{ $locale }}">
        @endforeach
    @endif
    @if (preg_match('/^[\w-]{20,100}$/D', $google))
        <meta name="google-site-verification" content="{{ $google }}">
    @endif
    @if ($author)
        <meta name="author" content="{{ $author }}">
    @endif
    @section('og')
        <meta property="og:title" content="{{ $title }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ $canonical ?: route('home') }}">
        <meta property="og:image" content="{{ asset('images/og-start.jpg') }}?v=2">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:description" content="{{ $description ?: $title }}">
    @show
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="{{ App\Http\Controllers\Web\AppController::COLOR }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $title }}">
    @if (preg_match('/^ca-pub-\d{10,20}$/D', (string) config('game.ads.client')))
        <meta name="google-adsense-account" content="{{ config('game.ads.client') }}">
    @endif
    <link rel="manifest" crossorigin="use-credentials" href="{{ route('app_manifest') }}">
    <link rel="apple-touch-icon" href="{{ mix('images/app-icon-apple.png') }}">
@endsection

@prepend('stylesheets')
    <link href="{{ mix('css/app.css') }}" rel="stylesheet">
@endprepend

@push('dialogs')
    {{-- It would cover the field for the code. --}}
    @unless (request()->routeIs('two_factor'))
        @include('partials.install-app')
    @endunless
@endpush

@prepend('javascripts')
    <script>
        window.SERVICE_WORKER_URL = '{{ mix('sw.js') }}';
        window.Translations = {
            error: {
                whoops: '{{ __('messages.error.whoops') }}',
                wrong: '{{ __('messages.error.wrong') }}'
            }
        };
    </script>
    <script src="{{ mix('js/manifest.js') }}"></script>
    <script src="{{ mix('js/vendor.js') }}"></script>
    @stack('engine')
    <script src="{{ mix('js/app.js') }}"></script>
@endprepend
