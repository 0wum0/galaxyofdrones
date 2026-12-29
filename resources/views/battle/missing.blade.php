@extends('layouts.main')

@section('subtitle', __('messages.battle_share.missing'))

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <article class="card battle-share">
            <div class="battle-share-cover" style="background-image: url('{{ App\Game\NewsManager::image('banner-battle') }}')"></div>
            <div class="card-body text-center">
                <h1 class="h4">{{ __('messages.battle_share.missing') }}</h1>
                <p class="mb-0">{{ __('messages.battle_share.missing_text') }}</p>
            </div>
            <div class="card-footer text-center">
                <a class="btn btn-primary" href="{{ route('home') }}">{{ __('messages.battle_share.back') }}</a>
            </div>
        </article>
        @include('partials.legal-links')
    </section>
@endsection
