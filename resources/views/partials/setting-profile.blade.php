<div v-if="isSelectedTab('profile')" class="modal-body separator">
    @include('partials.picture', [
        'url' => route('api_picture'), 'names' => App\Game\PictureManager::AVATARS, 'value' => 'user.avatar', 'changed' => 'user.avatar = $event',
        'title' => __('messages.picture.title'), 'help' => __('messages.picture.help'),
    ])
</div>
<form v-if="isSelectedTab('profile')" method="post" @submit.prevent="submit()">
    <div class="modal-body separator">
        <div class="form-group">
            <label class="required" for="email">
                {{ __('validation.attributes.email') }}
            </label>
            <input id="email"
                   class="form-control form-control-lg"
                   :class="{'is-invalid': hasError('email')}"
                   type="email"
                   name="email"
                   v-model="form.email"
                   placeholder="{{ __('validation.attributes.email') }}" required>
            <span v-if="hasError('email')" class="invalid-feedback">
                @{{ error('email') }}
            </span>
        </div>
        <div class="form-group">
            <label for="password">
                {{ __('validation.attributes.password') }}
            </label>
            <input id="password"
                   class="form-control form-control-lg"
                   :class="{'is-invalid': hasError('password')}"
                   type="password"
                   name="password"
                   v-model="form.password"
                   placeholder="{{ __('validation.attributes.password') }}">
            <span v-if="hasError('password')" class="invalid-feedback">
                @{{ error('password') }}
            </span>
        </div>
        <div class="form-group">
            <label for="password_confirmation">
                {{ __('validation.attributes.password_confirmation') }}
            </label>
            <input id="password_confirmation"
                   class="form-control form-control-lg"
                   :class="{'is-invalid': hasError('password_confirmation')}"
                   type="password"
                   name="password_confirmation"
                   v-model="form.password_confirmation"
                   placeholder="{{ __('validation.attributes.password_confirmation') }}">
            <span v-if="hasError('password_confirmation')" class="invalid-feedback">
                @{{ error('password_confirmation') }}
            </span>
        </div>
        <div class="form-check">
            <label class="form-check-label">
                <input class="form-check-input"
                       type="checkbox"
                       name="is_notification_enabled"
                       v-model="form.is_notification_enabled">
                {{ __('validation.attributes.is_notification_enabled') }}
            </label>
        </div>
        <div class="form-check">
            <label class="form-check-label">
                <input class="form-check-input"
                       type="checkbox"
                       name="is_online_visible"
                       v-model="form.is_online_visible">
                {{ __('messages.rank.visible') }}
            </label>
            <small class="d-block">{{ __('messages.rank.visible_help') }}</small>
        </div>
        @if (App\Game\ReturnManager::isEnabled())
            <div class="form-check">
                <label class="form-check-label">
                    <input class="form-check-input"
                           type="checkbox"
                           name="is_return_enabled"
                           v-model="form.is_return_enabled">
                    {{ __('messages.return.setting') }}
                </label>
                <small class="d-block">{{ __('messages.return.setting_help') }}</small>
            </div>
        @endif
    </div>
    <div class="modal-footer">
        <button class="btn btn-primary btn-lg btn-block"
                type="submit"
                :disabled="isSubmitted">
            {{ __('messages.save') }}
        </button>
    </div>
</form>
@if (App\Game\AdManager::isGoogleEnabled())
    <div v-if="isSelectedTab('profile')" class="modal-body separator">
        <h5>{{ __('messages.ad.consent_title') }}</h5>
        @include('partials.ad-consent')
    </div>
@endif
