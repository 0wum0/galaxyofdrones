<sound-setting v-if="isSelectedTab('sound')" inline-template>
    <div class="modal-body separator">
        <p>{{ __('messages.sound.description') }}</p>
        @foreach (['ping', 'ambient', 'battle'] as $name)
            <div class="form-check mb-3">
                <label class="form-check-label">
                    <input class="form-check-input" type="checkbox" v-model="form.{{ $name }}">
                    {{ __("messages.sound.{$name}") }}
                </label>
            </div>
        @endforeach
        <div v-if="hasSession" class="form-check mb-3">
            <label class="form-check-label">
                <input class="form-check-input" type="checkbox" v-model="form.silent">
                {{ __('messages.sound.silent') }}
                <small class="d-block">{{ __('messages.sound.silent_help') }}</small>
            </label>
        </div>
        <div class="fairness-notice">
            <img class="art" src="{{ App\Game\NewsManager::image('push-message') }}" alt="">
            <div>
                <h5>{{ __('messages.voice.title') }}</h5>
                <p v-if="!hasVoice" class="highlight-warning">{{ __('messages.voice.unsupported') }}</p>
                <template v-else>
                    <div class="form-check mb-2">
                        <label class="form-check-label">
                            <input class="form-check-input" type="checkbox" v-model="form.voice">
                            {{ __('messages.voice.enable') }}
                        </label>
                    </div>
                    <div v-if="form.voice" class="ml-4">
                        @foreach (App\Game\VoiceManager::TYPES as $type)
                            <div class="form-check mb-2">
                                <label class="form-check-label">
                                    <input class="form-check-input" type="checkbox" v-model="form.voice_{{ $type }}">
                                    {{ __("messages.voice.types.{$type}") }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-primary" @click="testVoice({{ Illuminate\Support\Js::from(__('messages.voice.test_text')) }})">
                        <i class="fas fa-bullhorn"></i>
                        {{ __('messages.voice.test') }}
                    </button>
                    <small class="d-block mt-2">{{ __('messages.voice.made') }}</small>
                    <div v-if="voiceResult" class="mt-2" role="status">
                        <p v-if="voiceResult === 'waiting'" class="mb-0">{{ __('messages.voice.waiting') }}</p>
                        <p v-else-if="voiceResult === 'started'" class="mb-0">
                            <span class="highlight-success">{{ __('messages.voice.started') }}</span>
                            {{ __('messages.voice.started_help') }}
                        </p>
                        <p v-else class="highlight-warning mb-0">{{ __('messages.voice.not_started') }} (@{{ voiceResult }})</p>
                    </div>
                </template>
            </div>
        </div>
        <div class="form-group">
            <label for="sound-volume">{{ __('messages.sound.volume') }}: @{{ form.volume }} %</label>
            <input id="sound-volume" class="custom-range" type="range" min="0" max="100" step="5" v-model.number="form.volume">
        </div>
        <button type="button" class="btn btn-primary" @click="test()">
            <i class="fas fa-volume-up"></i>
            {{ __('messages.sound.test') }}
        </button>
    </div>
</sound-setting>
