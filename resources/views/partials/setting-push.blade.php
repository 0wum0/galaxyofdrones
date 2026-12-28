<push-setting v-if="isSelectedTab('push')" :default-types='@json(App\Game\PushManager::defaultTypes())' inline-template>
    <form method="post" @submit.prevent="save()">
        <div class="art-banner art-banner-square">
            <img src="{{ App\Game\NewsManager::image('push-alert') }}" alt="">
            <p>{{ __('messages.push.description') }}</p>
        </div>
        <div class="modal-body separator">
            <h6>{{ __('messages.push.app') }}</h6>
            <p v-if="isApp" class="highlight-success mb-0">
                <i class="fas fa-check"></i>
                {{ __('messages.push.is_app') }}
            </p>
            <p v-else-if="needsApp" class="mb-0">{{ __('messages.push.install_apple') }}</p>
            <button v-else-if="canInstall" class="btn btn-primary" type="button" @click="install()">
                <i class="fas fa-download"></i>
                {{ __('messages.push.install') }}
            </button>
            <p v-else class="mb-0">{{ __('messages.push.install_menu') }}</p>
        </div>
        <div class="modal-body separator">
            <h6>{{ __('messages.push.plural') }}</h6>
            <p v-if="needsApp" class="mb-0">{{ __('messages.push.needs_app') }}</p>
            <p v-else-if="!isSupported" class="highlight-danger mb-0">{{ __('messages.push.unsupported') }}</p>
            <p v-else-if="permission === 'denied' && isApp" class="highlight-danger mb-0">{{ __('messages.push.denied_app') }}</p>
            <p v-else-if="permission === 'denied'" class="highlight-danger mb-0">{{ __('messages.push.denied') }}</p>
            <template v-else>
                <p v-if="isActive" class="highlight-success">
                    <i class="fas fa-check"></i>
                    {{ __('messages.push.is_active') }}
                </p>
                @foreach (App\Game\PushManager::TYPES as $type => $values)
                    <div class="form-check mb-2">
                        <label class="form-check-label">
                            <input class="form-check-input" type="checkbox" value="{{ $type }}" v-model="types">
                            {{ __("messages.push.types.{$type}") }}
                        </label>
                    </div>
                @endforeach
                <p class="text-muted mb-0">{{ __('messages.push.device') }}</p>
            </template>
        </div>
        <div v-if="message" class="modal-body separator">
            @foreach (['saved', 'tested', 'disabled', 'dismissed', 'service', 'failed'] as $message)
                <p v-if="message === '{{ $message }}'" class="{{ in_array($message, ['dismissed', 'service', 'failed']) ? 'highlight-danger' : 'highlight-success' }} mb-0" role="status">
                    {{ __("messages.push.{$message}") }}
                </p>
            @endforeach
            <small v-if="code" class="text-muted">{{ __('messages.push.code') }} @{{ code }}</small>
        </div>
        <div v-if="!needsApp && isSupported && permission !== 'denied'" class="modal-footer">
            <button v-if="isActive" class="btn btn-danger btn-lg" type="button" :disabled="isSubmitted" @click="disable()">
                {{ __('messages.push.disable') }}
            </button>
            <button v-if="isActive" class="btn btn-secondary btn-lg" type="button" :disabled="isSubmitted" @click="test()">
                {{ __('messages.push.test') }}
            </button>
            <button class="btn btn-primary btn-lg flex-fill" type="submit" :disabled="isSubmitted">
                <template v-if="isActive">{{ __('messages.save') }}</template>
                <template v-else>{{ __('messages.push.enable') }}</template>
            </button>
        </div>
    </form>
</push-setting>
