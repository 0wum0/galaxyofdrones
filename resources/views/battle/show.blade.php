@extends('layouts.main')

@php
    $name = $share->user->username;
    $title = __('messages.battle_share.'.($isWon ? 'won' : 'lost'), ['name' => $name]);
    $sides = [$battle['attacker']['username'], $battle['defender']['username']];
    $losses = array_map(fn ($units) => array_sum(array_column($units, 'losses')), [$battle['attacker_units'], $battle['defender_units']]);
    $counts = array_map(fn ($units) => array_sum(array_column($units, 'quantity')), [$battle['attacker_units'], $battle['defender_units']]);
@endphp

@section('subtitle', $title)

@section('og')
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ route('battle_share', $share->token) }}">
    <meta property="og:image" content="{{ url(App\Game\NewsManager::image('banner-battle')) }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:description" content="{{ __('messages.battle_share.og_text', ['title' => setting('title')]) }}">
    <meta name="twitter:card" content="summary_large_image">
@endsection

@section('body')
    <script>
        window.IMAGES = @json(App\Support\Appearance::map());
    </script>
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <battle-share :battle="{{ Illuminate\Support\Js::encode($battle) }}" inline-template>
            <article class="card battle-share">
                <button type="button"
                        class="battle-share-cover"
                        style="background-image: url('{{ App\Game\NewsManager::image('banner-battle') }}')"
                        @click="watch()">
                    <i class="fas fa-play" aria-hidden="true"></i>
                    <strong>{{ __('messages.battle_view.title') }}</strong>
                </button>
                <div class="card-body text-center">
                    <h1 class="h4 {{ $isWon ? 'highlight-success' : 'highlight-warning' }}" v-pre>{{ $title }}</h1>
                    <p class="text-muted">{{ $share->battleLog->created_at->locale(app()->getLocale())->diffForHumans() }}</p>
                    <div class="battle-share-sides" v-pre>
                        @foreach ($sides as $index => $side)
                            <div>
                                <small>{{ __('messages.battle_share.'.($index ? 'defender' : 'attacker')) }}</small>
                                <strong>{{ $side }}</strong>
                                @if ($index && $battle['enemy'])
                                    <span>{{ __('messages.enemy.damage') }}: {{ number_format($battle['enemy']['damage'], 0, ',', '.') }}</span>
                                @else
                                    <span>{{ number_format($counts[$index], 0, ',', '.') }} {{ __('messages.battle_view.drones') }}</span>
                                    <span>{{ number_format($losses[$index], 0, ',', '.') }} {{ __('messages.battle_view.losses') }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="card-footer text-center">
                    @guest
                        <p>{{ __('messages.battle_share.'.($hasGift ? 'invite_gift' : 'invite')) }}</p>
                        <a class="btn btn-success btn-lg" href="{{ $registerUrl }}">
                            <i class="fas fa-rocket"></i> {{ __('messages.battle_share.play') }}
                        </a>
                        <p class="mt-2 mb-0"><a href="{{ route('login') }}">{{ __('messages.battle_share.login') }}</a></p>
                    @else
                        <a class="btn btn-primary" href="{{ route('home') }}">{{ __('messages.battle_share.back') }}</a>
                    @endguest
                </div>
            </article>
        </battle-share>
        @include('partials.battle-view')
        @include('partials.legal-links')
    </section>
@endsection
