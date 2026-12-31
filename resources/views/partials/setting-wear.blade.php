<wear-setting v-if="isSelectedTab('wear')"
              url="{{ route('api_wearable') }}"
              code-url="{{ route('api_wearable_code') }}"
              inline-template>
    <form method="post" class="wear-setting" @submit.prevent="submit()">
        <div class="art-banner art-banner-square">
            <img src="{{ App\Game\NewsManager::image('wear') }}" alt="">
            <p>{{ __('messages.wear.description') }}</p>
        </div>
        <div class="modal-body separator">
            <template v-if="!name">
                <p v-if="isConnected" class="highlight-success" role="status">
                    <i class="fas fa-check-circle"></i>
                    {{ __('messages.wear.connected') }}
                </p>
                <label for="wear-code">{{ __('messages.wear.steps') }}</label>
                <div class="input-group">
                    <input id="wear-code" class="form-control wear-code" type="text" maxlength="8" autocomplete="off"
                           autocapitalize="characters" spellcheck="false" placeholder="ABC234" v-model.trim="code" required>
                    <div class="input-group-append">
                        <button class="btn btn-success" type="submit" :disabled="isSubmitted">{{ __('messages.wear.next') }}</button>
                    </div>
                </div>
            </template>
            <template v-else>
                <p>@{{ @json(__('messages.wear.confirm')).replace(':name', name) }}</p>
                <button class="btn btn-success" type="submit" :disabled="isSubmitted">{{ __('messages.wear.connect') }}</button>
                <button class="btn btn-secondary" type="button" :disabled="isSubmitted" @click="cancel()">{{ __('messages.cancel') }}</button>
            </template>
            <p v-if="failure" class="highlight-danger mt-3 mb-0" role="alert">
                <template v-if="failure === true">{{ __('messages.wear.failed') }}</template>
                <template v-else>@{{ failure }}</template>
            </p>
        </div>
        <div v-if="devices" class="modal-body separator">
            <h6>{{ __('messages.wear.devices') }}</h6>
            <p v-if="!devices.length" class="mb-0">{{ __('messages.wear.empty') }}</p>
            <div v-for="device in devices" :key="device.id" class="wear-device">
                <i class="fas fa-clock"></i>
                <div>
                    <strong>@{{ device.name }}</strong>
                    <small>{{ __('messages.wear.last_used') }} @{{ device.last_used_at | fromNow }}</small>
                </div>
                <button class="btn btn-sm btn-secondary" type="button" :disabled="isSubmitted" @click="disconnect(device)">{{ __('messages.wear.disconnect') }}</button>
            </div>
        </div>
    </form>
</wear-setting>
