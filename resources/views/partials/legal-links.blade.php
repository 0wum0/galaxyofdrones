@if (App\Http\Controllers\Web\LegalController::isComplete())
    <nav class="legal-links" aria-label="{{ __('messages.legal.title') }}">
        <a href="{{ route('imprint') }}">{{ __('messages.legal.imprint') }}</a>
        <a href="{{ route('privacy') }}">{{ __('messages.legal.privacy') }}</a>
    </nav>
@endif
