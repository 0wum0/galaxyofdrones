@extends('layouts.main')

@php
    use App\Game\NewsManager;

    $title = setting('title');
    $questions = __('welcome.questions');
@endphp

@section('title', "{$title} – ".__('welcome.title'))
@section('description', __('welcome.description'))
@section('canonical', route('home'))

@section('body')
    @include('partials.start-scene')
    <div class="welcome">
        @include('welcome.head')
        <main>
            <section class="welcome-hero">
                <h1>{{ __('welcome.headline') }}</h1>
                <p>{{ __('welcome.intro') }}</p>
                <a href="{{ route('register') }}" class="btn btn-success btn-lg"><i class="fas fa-rocket"></i> {{ __('welcome.play') }}</a>
                <a href="{{ route('login') }}" class="btn btn-primary btn-lg"><i class="fas fa-sign-in-alt"></i> {{ __('messages.auth.login') }}</a>
                <ul>
                    @foreach (__('welcome.facts') as $fact)
                        <li><i class="fas fa-check"></i> {{ $fact }}</li>
                    @endforeach
                </ul>
            </section>

            <section class="welcome-shots" aria-label="{{ __('welcome.shots_title') }}">
                @foreach (__('welcome.shots') as $name => $text)
                    <figure>
                        <img src="{{ NewsManager::image("shot-{$name}") }}" alt="{{ $text }}" width="960" height="600" @if (! $loop->first) loading="lazy" @endif>
                        <figcaption>{{ $text }}</figcaption>
                    </figure>
                @endforeach
            </section>

            <section>
                <h2>{{ __('welcome.features_title') }}</h2>
                <div class="welcome-grid">
                    @foreach (__('welcome.features') as $image => [$name, $text])
                        <article>
                            <img src="{{ NewsManager::image($image) }}" alt="" loading="lazy">
                            <div>
                                <h3>{{ $name }}</h3>
                                <p>{{ $text }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section>
                <h2>{{ __('welcome.steps_title') }}</h2>
                <ol class="welcome-way">
                    @foreach (__('welcome.steps') as [$name, $text])
                        <li>
                            <strong>{{ $name }}</strong>
                            <span>{{ $text }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>

            <section class="welcome-questions">
                <h2>{{ __('welcome.questions_title') }}</h2>
                @foreach ($questions as [$question, $answer])
                    <details @if ($loop->first) open @endif>
                        <summary>{{ $question }}</summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
                <p><a href="{{ route('guide') }}">{{ __('welcome.more') }}</a></p>
            </section>

            <section class="welcome-hero">
                <h2>{{ __('welcome.last') }}</h2>
                <a href="{{ route('register') }}" class="btn btn-success btn-lg"><i class="fas fa-rocket"></i> {{ __('welcome.play') }}</a>
            </section>
        </main>
        @include('partials.languages')
        @include('partials.legal-links')
    </div>
    @include('welcome.data', ['data' => [
        [
            '@type' => 'VideoGame',
            'name' => $title,
            'url' => route('home'),
            'description' => __('welcome.description'),
            'image' => NewsManager::image('shot-planet'),
            'genre' => ['Strategy', 'Science Fiction', 'MMO'],
            'gamePlatform' => ['Web browser', 'Android', 'iOS'],
            'applicationCategory' => 'Game',
            'operatingSystem' => 'Any',
            'playMode' => 'MultiPlayer',
            'inLanguage' => app()->getLocale(),
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
        ],
        App\Http\Controllers\Web\GuideController::questions($questions),
    ]])
@endsection
