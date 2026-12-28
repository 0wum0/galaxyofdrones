<sound-setting v-if="isSelectedTab('sound')" inline-template>
    <div class="modal-body separator">
        <p>{{ __('messages.sound.description') }}</p>
        @foreach (['ping', 'ambient'] as $name)
            <div class="form-check mb-3">
                <label class="form-check-label">
                    <input class="form-check-input" type="checkbox" v-model="form.{{ $name }}">
                    {{ __("messages.sound.{$name}") }}
                </label>
            </div>
        @endforeach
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
