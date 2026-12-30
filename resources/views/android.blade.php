@extends('layouts.main')

@section('subtitle', __('messages.android.title'))

@section('description'){{ __('messages.android.text') }}@endsection

@section('body')
    @include('partials.start-scene')
    <section class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <article class="card android-app">
            <div class="android-app-cover" style="background-image: url('{{ App\Game\NewsManager::image('android') }}')"></div>
            <div class="card-body">
                <h1 class="h4 text-center">{{ __('messages.android.title') }}</h1>
                <p class="text-center">{{ __('messages.android.text') }}</p>
                @unless ($isPublic)
                    <p class="alert alert-warning">{{ __('messages.android.hidden') }}</p>
                @endunless
                <a class="btn btn-success btn-lg btn-block" href="{{ $release['url'] }}" download>
                    <i class="fab fa-android"></i>
                    {{ __('messages.android.download') }}
                </a>
                <p class="android-app-version">
                    {{ __('messages.android.version', ['version' => $release['version_name'], 'size' => (int) round($release['size'] / 1048576)]) }}
                </p>
                <ul class="android-app-points">
                    @foreach (['galaxy' => 'fa-globe', 'fast' => 'fa-bolt', 'push' => 'fa-bell', 'account' => 'fa-user-check'] as $point => $icon)
                        <li>
                            <i class="fas {{ $icon }}"></i>
                            <span>
                                <strong>{{ __("messages.android.{$point}") }}</strong>
                                {{ __("messages.android.{$point}_text") }}
                            </span>
                        </li>
                    @endforeach
                </ul>
                <h2 class="h5">{{ __('messages.android.steps') }}</h2>
                <ol class="android-app-steps">
                    @foreach (__('messages.android.step') as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
                <details>
                    <summary>{{ __('messages.android.check') }}</summary>
                    <p class="mb-1">{{ __('messages.android.check_text') }}</p>
                    <code class="android-app-hash">{{ $release['sha256'] }}</code>
                </details>
            </div>
            <div class="card-footer text-center">
                <a class="btn btn-primary" href="{{ route('home') }}">{{ __('messages.battle_share.back') }}</a>
            </div>
        </article>
        @include('partials.legal-links')
    </section>
@endsection
