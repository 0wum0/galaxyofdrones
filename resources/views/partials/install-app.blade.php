@php
    $isAndroidApp = App\Support\AndroidApp::isRequest();
    $androidUrl = App\Support\AndroidApp::isPublic() ? route('android') : null;
    $appleUrl = App\Support\AppleApp::url();
    $isAndroidUpdate = $androidUrl && App\Support\AndroidApp::isOutdated();
@endphp
@if (! request()->routeIs('android') && (! $isAndroidApp || $isAndroidUpdate))
<div id="install-app" class="install-app" role="dialog" aria-label="{{ __('messages.push.install') }}" @if ($androidUrl) data-android="{{ $androidUrl }}" data-android-text="{{ __('messages.android.'.($isAndroidUpdate ? 'update' : 'offer')) }}" @endif @if ($appleUrl) data-apple="{{ $appleUrl }}" data-apple-text="{{ __('messages.push.app_store') }}" @endif hidden>
    <button type="button" class="close" aria-label="{{ __('messages.cancel') }}" data-install-close>&times;</button>
    <div class="install-app-text">
        <img src="{{ mix('images/app-icon-192.png') }}" alt="">
        <p>
            <strong>{{ __($isAndroidUpdate ? 'messages.android.update_title' : 'messages.push.install_title') }}</strong>
            {{ __($isAndroidUpdate ? 'messages.android.update_text' : 'messages.push.install_text') }}
        </p>
    </div>
    <p class="install-app-help" data-install-help="apple" hidden>{{ __('messages.push.install_apple') }}</p>
    <p class="install-app-help" data-install-help="menu" hidden>{{ __('messages.push.install_menu') }}</p>
    <button type="button" class="btn btn-primary btn-lg btn-block" data-install-start>
        <i class="fas fa-download"></i>
        <span>{{ __('messages.push.install') }}</span>
    </button>
</div>
@endif
