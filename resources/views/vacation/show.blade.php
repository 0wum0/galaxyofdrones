@extends('layouts.main')

@section('subtitle', __('messages.vacation.title'))

@section('body')
    @include('partials.start-scene')
    <section id="app" class="container-app container-app-standalone">
        <a class="logo" href="{{ route('home') }}">
            <img class="img-fluid" src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}">
        </a>
        <article class="card battle-share">
            <div class="battle-share-cover" style="background-image: url('{{ App\Game\NewsManager::image('banner-vacation') }}')"></div>
            <div class="card-body text-center">
                <h1 class="h4">{{ __('messages.vacation.active') }}</h1>
                <p>{{ __('messages.vacation.active_text', ['datetime' => $until]) }}</p>
                @if ($returnsAt->isFuture())
                    <p class="highlight-warning mb-0">{{ __('messages.vacation.returns_at', ['datetime' => $returnsAtText]) }}</p>
                @else
                    <p class="mb-0">{{ __('messages.vacation.can_return') }}</p>
                @endif
            </div>
            <div class="card-footer text-center">
                <form method="post" action="{{ route('vacation_end') }}">
                    @csrf
                    @method('delete')
                    <a class="btn btn-secondary" href="{{ route('logout') }}" data-logout>{{ __('messages.vacation.logout') }}</a>
                    @unless ($returnsAt->isFuture())
                        <button class="btn btn-success" type="submit">{{ __('messages.vacation.end') }}</button>
                    @endunless
                </form>
            </div>
        </article>
        @include('partials.legal-links')
    </section>
@endsection
