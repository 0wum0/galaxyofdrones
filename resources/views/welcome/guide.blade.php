@extends('layouts.main')

@section('title', __('welcome.guide_title').' – '.setting('title'))
@section('description', __('welcome.guide_description'))
@section('canonical', route('guide'))

@section('body')
    @include('partials.start-scene')
    <div class="welcome">
        @include('welcome.head')
        <main>
            <section class="welcome-hero">
                <h1>{{ __('welcome.guide_title') }}</h1>
                <p>{{ __('welcome.guide_description') }}</p>
            </section>
            <section class="welcome-grid">
                @foreach ($areas as $slug => $area)
                    <article>
                        <img src="{{ $area['image'] }}" alt="" loading="lazy">
                        <div>
                            <h2><a href="{{ route('guide_area', $slug) }}">{{ $area['title'] }}</a></h2>
                            <p>{{ $area['intro'] }}</p>
                        </div>
                    </article>
                @endforeach
            </section>
            <section class="welcome-hero">
                <a href="{{ route('register') }}" class="btn btn-success btn-lg"><i class="fas fa-rocket"></i> {{ __('welcome.play') }}</a>
            </section>
        </main>
        @include('partials.legal-links')
    </div>
@endsection
