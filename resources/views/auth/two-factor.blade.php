@extends('layouts.main')

@section('subtitle', __('messages.two_factor.title'))

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <form class="card battle-share" action="{{ route('two_factor') }}" method="post">
            @csrf
            <div class="battle-share-cover two-factor-cover" style="background-image: url('{{ App\Game\NewsManager::image('banner-two-factor') }}')"></div>
            <div class="card-body">
                <h1 class="h4 text-center">{{ __('messages.two_factor.login') }}</h1>
                <p class="text-center">{{ __('messages.two_factor.login_text') }}</p>
                <input class="form-control form-control-lg text-center {{ $errors->has('code') ? 'is-invalid' : '' }}"
                       type="text"
                       name="code"
                       maxlength="30"
                       autocomplete="one-time-code"
                       autocapitalize="none"
                       placeholder="123456"
                       aria-label="{{ __('messages.two_factor.code') }}"
                       autofocus
                       required>
                @if ($errors->has('code'))
                    <span class="invalid-feedback" role="alert">{{ $errors->first('code') }}</span>
                @endif
                <p class="mt-3 mb-0"><small>{{ __('messages.two_factor.login_help') }}</small></p>
            </div>
            <div class="card-footer">
                <button class="btn btn-primary btn-lg btn-block" type="submit">{{ __('messages.auth.login') }}</button>
            </div>
            <div class="card-footer text-center">
                <a href="{{ route('login') }}">{{ __('messages.two_factor.back') }}</a>
            </div>
        </form>
        @include('partials.legal-links')
    </section>
@endsection

@push('javascripts')
    @include('partials.flash')
@endpush
