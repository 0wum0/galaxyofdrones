@extends('layouts.main')

@section('subtitle', __('messages.return.stop.title'))

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <article class="card battle-share">
            <div class="battle-share-cover" style="background-image: url('{{ App\Game\NewsManager::image('banner-return') }}')"></div>
            <div class="card-body text-center">
                <h1 class="h4">{{ $isDone ? __('messages.return.stop.done') : __('messages.return.stop.title') }}</h1>
                <p class="mb-0">{{ $isDone ? __('messages.return.stop.done_text') : __('messages.return.stop.text') }}</p>
            </div>
            <div class="card-footer text-center">
                @if ($isDone)
                    <a class="btn btn-primary" href="{{ route('home') }}">{{ __('messages.play_now') }}</a>
                @else
                    <form method="post" action="{{ request()->fullUrl() }}">
                        <button class="btn btn-success" type="submit">{{ __('messages.return.stop.button') }}</button>
                    </form>
                @endif
            </div>
        </article>
        @include('partials.legal-links')
    </section>
@endsection
