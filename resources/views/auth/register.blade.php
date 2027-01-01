@extends('layouts.main')

@php
    $subtitle = __('messages.auth.register');
@endphp

@section('subtitle', $subtitle)
@section('description', __('welcome.description'))
@section('canonical', route('register'))

@if ($recruiter)
    @section('og')
        <meta property="og:title" content="{{ __('messages.referral.og_title', ['name' => $recruiter->username, 'title' => setting('title')]) }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ route('invite', $recruiter->username) }}">
        <meta property="og:image" content="{{ url(App\Game\NewsManager::image('invite-preview')) }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        @php $video = url(mix('videos/invite-'.(app()->getLocale() === 'de' ? 'de' : 'en').'.mp4')); @endphp
        <meta property="og:video" content="{{ $video }}">
        <meta property="og:video:type" content="video/mp4">
        <meta property="og:video:width" content="864">
        <meta property="og:video:height" content="864">
        <meta property="og:description" content="{{ __('messages.auth.tagline') }}. {{ __('messages.auth.tagline_text') }}">
        <meta name="twitter:card" content="summary_large_image">
    @endsection
@endif

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid"
                 src="{{ mix('images/logo.png') }}"
                 alt="{{ setting('title') }}">
        </a>
        <div class="start-tagline">
            <h1>{{ __('messages.auth.tagline') }}</h1>
            <p>{{ __('messages.auth.tagline_text') }}</p>
        </div>
        <div class="card">
            <div class="card-header">
                <h5 class="card-title">
                    <i class="fas fa-user-plus"></i>
                    {{ $subtitle }}
                </h5>
            </div>
            <form action="{{ route('register') }}" method="post">
                {{ csrf_field() }}

                @if ($recruiter)
                    <div class="card-body border-bottom border-primary referral-welcome">
                        <img src="{{ App\Game\NewsManager::image($gift ? 'invite-gift' : 'achievement-friend') }}" alt="">
                        <div>
                            <p><strong>{{ __('messages.referral.invited', ['name' => $recruiter->username]) }}</strong></p>
                            @if ($gift && ($gift['energy'] || $gift['solarion']))
                                <p>{{ __('messages.referral.your_gift') }}</p>
                                @if ($gift['energy'])
                                    <span class="highlight-warning"><i class="fas fa-bolt"></i> +{{ $gift['energy'] }} {{ __('messages.energy') }}</span>
                                @endif
                                @if ($gift['solarion'])
                                    <span class="highlight-success"><i class="fas fa-sun"></i> +{{ $gift['solarion'] }} {{ __('messages.solarion.name') }}</span>
                                @endif
                            @endif
                        </div>
                    </div>
                @endif
                <div class="card-body">
                    <div class="form-group">
                        <label class="required" for="username">
                            {{ __('validation.attributes.username') }}
                        </label>
                        <input id="username"
                               class="form-control form-control-lg {{ $errors->has('username') ? 'is-invalid' : '' }}"
                               type="text"
                               name="username"
                               value="{{ old('username') }}"
                               placeholder="{{ __('validation.attributes.username') }}" required>
                        @if ($errors->has('username'))
                            <span class="invalid-feedback">
                                {{ $errors->first('username') }}
                            </span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="required" for="email">
                            {{ __('validation.attributes.email') }}
                        </label>
                        <input id="email"
                               class="form-control form-control-lg {{ $errors->has('email') ? 'is-invalid' : '' }}"
                               type="email"
                               name="email"
                               value="{{ old('email') }}"
                               placeholder="{{ __('validation.attributes.email') }}" required>
                        @if ($errors->has('email'))
                            <span class="invalid-feedback">
                                {{ $errors->first('email') }}
                            </span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="required" for="password">
                            {{ __('validation.attributes.password') }}
                        </label>
                        <input id="password"
                               class="form-control form-control-lg {{ $errors->has('password') ? 'is-invalid' : '' }}"
                               type="password"
                               name="password"
                               placeholder="{{ __('validation.attributes.password') }}" required>
                        @if ($errors->has('password'))
                            <span class="invalid-feedback">
                                {{ $errors->first('password') }}
                            </span>
                        @endif
                    </div>
                    <div class="form-group mb-0">
                        <label class="required" for="password_confirmation">
                            {{ __('validation.attributes.password_confirmation') }}
                        </label>
                        <input id="password_confirmation"
                               class="form-control form-control-lg {{ $errors->has('password_confirmation') ? 'is-invalid' : '' }}"
                               type="password"
                               name="password_confirmation"
                               placeholder="{{ __('validation.attributes.password_confirmation') }}" required>
                        @if ($errors->has('password_confirmation'))
                            <span class="invalid-feedback">
                                {{ $errors->first('password_confirmation') }}
                            </span>
                        @endif
                    </div>
                    @if (App\Http\Controllers\Web\LegalController::isComplete())
                        <p class="mt-3 mb-0">
                            <small>
                                {{ __('messages.legal.register') }}
                                <a href="{{ route('privacy') }}" target="_blank">{{ __('messages.legal.privacy') }}</a>
                                <br>
                                {{ __('messages.legal.accept') }}
                                <a href="{{ route('terms') }}" target="_blank">{{ __('messages.legal.terms') }}</a>
                            </small>
                        </p>
                    @endif
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary btn-lg btn-block" type="submit">
                        {{ $subtitle }}
                    </button>
                </div>
                <div class="card-footer text-center">
                    <p class="mb-1">
                        <a href="{{ route('password.request') }}">
                            {{ __('messages.auth.forgot') }}
                        </a>
                    </p>
                    <p class="mb-0">
                        {{ __('messages.auth.already_have') }}
                        <a href="{{ route('login') }}">
                            {{ __('messages.auth.login') }}
                        </a>
                    </p>
                </div>
            </form>
        </div>
        @include('partials.languages')
        @include('partials.legal-links')
    </section>
@endsection

@push('javascripts')
    @include('partials.flash')
@endpush
