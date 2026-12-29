{{-- The button on top of the public pages. --}}
<header class="welcome-top">
    <a href="{{ route('home') }}"><img src="{{ mix('images/logo.png') }}" alt="{{ setting('title') }}"></a>
    <nav>
        <a href="{{ route('guide') }}">{{ __('welcome.guide') }}</a>
        <a href="{{ route('login') }}" class="btn btn-outline-primary">{{ __('messages.auth.login') }}</a>
    </nav>
</header>
