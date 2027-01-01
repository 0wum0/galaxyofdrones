@if (App\Http\Controllers\Web\LegalController::isComplete())
    <nav class="legal-links" aria-label="{{ __('messages.legal.title') }}">
        <a href="{{ route('imprint') }}">{{ __('messages.legal.imprint') }}</a>
        <a href="{{ route('privacy') }}">{{ __('messages.legal.privacy') }}</a>
        <a href="{{ route('deletion') }}">{{ __('messages.legal.deletion') }}</a>
        @if (config('game.shop.is_enabled'))
            <a href="{{ route('terms') }}">{{ __('messages.legal.terms') }}</a>
            <a href="{{ route('withdrawal') }}">{{ __('messages.legal.withdrawal') }}</a>
        @endif
    </nav>
@endif
