<div id="install-app" class="install-app" role="dialog" aria-label="{{ __('messages.push.install') }}" hidden>
    <button type="button" class="close" aria-label="{{ __('messages.cancel') }}" data-install-close>&times;</button>
    <div class="install-app-text">
        <img src="{{ mix('images/app-icon-192.png') }}" alt="">
        <p>
            <strong>{{ __('messages.push.install_title') }}</strong>
            {{ __('messages.push.install_text') }}
        </p>
    </div>
    <p class="install-app-help" data-install-help="apple" hidden>{{ __('messages.push.install_apple') }}</p>
    <p class="install-app-help" data-install-help="menu" hidden>{{ __('messages.push.install_menu') }}</p>
    <button type="button" class="btn btn-primary btn-lg btn-block" data-install-start>
        <i class="fas fa-download"></i>
        {{ __('messages.push.install') }}
    </button>
</div>
