@extends('layouts.main')

@php
    // The game has to work even if the server can not create the key.
    $pushKey = config('game.push.is_enabled')
        ? rescue(fn () => app(App\Support\WebPush::class)->publicKey())
        : null;
@endphp

@section('body')
    <script>
        window.IMAGES = @json(App\Support\Appearance::map());
        window.SYNC_URL = '{{ route('api_sync') }}';
        window.SYNC_INTERVAL = {{ config('app.sync_interval') * 1000 }};
        @if ($pushKey)
            window.PUSH = {{ Illuminate\Support\Js::from([
                'user' => auth()->id(),
                'key' => $pushKey,
                'url' => route('api_push'),
                'testUrl' => route('api_push_test'),
            ]) }};
        @endif
    </script>
    <section id="app" class="container-app" v-cloak>
        @include('partials.sidebar')
        @include('partials.player')
        @include('partials.monitor')
        <player-notes collapse-title="{{ __('messages.notes.collapse') }}" expand-title="{{ __('messages.notes.expand') }}">
            @include('partials.advice')
            @include('partials.season-bar')
            @include('partials.progress-notes')
            @include('partials.tournament-note')
            @include('partials.galaxy-event')
            @include('partials.news-ticker')
            @if ($pushKey)
                @include('partials.push-hint')
            @endif
            @include('partials.tutorial')
        </player-notes>

        @yield('content')

        @includeWhen(App\Game\ChatManager::isEnabled(), 'partials.chat')
        @include('partials.battle-view')
        @include('partials.celebration')
        @include('partials.tutorial-popup')
        @include('partials.unlocks')
        @include('partials.guide')
        @include('partials.alliance')
        @if (App\Game\CampaignManager::isEnabled())
            @include('partials.campaign')
        @endif
        @include('partials.contract')
        @include('partials.enemy')
        @include('partials.espionage')
        @include('partials.faq')
        @include('partials.fleet')
        @include('partials.fleets')
        @include('partials.empire')
        @includeWhen(config('game.commander.is_enabled'), 'partials.commanders')
        @includeWhen(App\Game\OfficerManager::isEnabled(), 'partials.officers')
        @includeWhen(config('game.pass.is_enabled'), 'partials.pass')
        @includeWhen(config('game.territory.is_enabled'), 'partials.territory')
        @includeWhen(config('game.skin.is_enabled'), 'partials.skins')
        @includeWhen(App\Game\FocusManager::isEnabled() || App\Game\DecorManager::isEnabled(), 'partials.style')
        @include('partials.forum')
        @include('partials.helpdesk')
        @include('partials.bug-report')
        @include('partials.watch-alert')
        @include('partials.lexicon')
        @include('partials.market')
        @include('partials.mailbox')
        @include('partials.message')
        @includeWhen(! App\Support\Universe::isSeason(), 'partials.announcement')
        @include('partials.away')
        @include('partials.daily-reward')
        @include('partials.mothership')
        @include('partials.news')
        @include('partials.profile')
        @includeWhen(config('game.friend.is_enabled'), 'partials.friends')
        @if (config('game.referral.is_enabled') && ! App\Support\Universe::isSeason())
            @include('partials.referral')
        @endif
        @include('partials.report')
        @include('partials.season')
        @include('partials.setting')
        @include('partials.shop')
        @include('partials.house-ad')
        @include('partials.task')
        @include('partials.tournament')
        @includeWhen(App\Game\BeautyManager::isEnabled(), 'partials.beauty')
        @include('partials.trophy')
        @include('partials.unit-progress')
    </section>
    <div class="app-loading">
        <img src="{{ mix('images/app-icon-192.png') }}" alt="">
        <span>{{ __('messages.loading') }}</span>
    </div>
@endsection
