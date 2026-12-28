<effect-setting v-if="isSelectedTab('effect')" inline-template>
    <div class="modal-body separator">
        <p>{{ __('messages.effect.description') }}</p>
        @foreach (['high', 'low', 'off'] as $level)
            <div class="form-check mb-3">
                <label class="form-check-label">
                    <input class="form-check-input" type="radio" name="effects" value="{{ $level }}" v-model="level">
                    {{ __("messages.effect.{$level}") }}
                    <small class="d-block text-muted">{{ __("messages.effect.{$level}_help") }}</small>
                </label>
            </div>
        @endforeach
    </div>
</effect-setting>
