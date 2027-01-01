@extends('layouts.main')

@php
    $subtitle = __("messages.legal.{$name}");
@endphp

@section('subtitle', $subtitle)

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid"
                 src="{{ mix('images/logo.png') }}"
                 alt="{{ setting('title') }}">
        </a>
        <article class="card legal">
            <div class="card-header">
                <h1 class="card-title h5">
                    <i class="fas {{ ['imprint' => 'fa-address-card', 'privacy' => 'fa-user-shield', 'terms' => 'fa-file-contract', 'withdrawal' => 'fa-undo', 'deletion' => 'fa-user-times'][$name] }}"></i>
                    {{ $subtitle }}
                </h1>
            </div>
            <div class="art-banner art-banner-square">
                <img src="{{ App\Game\NewsManager::image('legal') }}" alt="">
                <p>{{ __("messages.legal.{$name}_text") }}</p>
            </div>
            <div class="card-body legal-text">
                @unless ($isComplete)
                    <p class="highlight-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        {{ __('messages.legal.incomplete') }}
                    </p>
                @endunless
                @include($content)
            </div>
            <div class="card-footer text-center">
                <a href="{{ route('home') }}">{{ __('messages.legal.back') }}</a>
            </div>
        </article>
        @include('partials.legal-links')
    </section>
@endsection
