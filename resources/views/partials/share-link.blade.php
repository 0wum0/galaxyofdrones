{{-- The parameter "data" is the expression with the link. --}}
<share-link :data="{{ $data }}" inline-template>
    <div>
        <label :for="`share-link-${_uid}`">{{ $label }}</label>
        <div class="input-group">
            <input :id="`share-link-${_uid}`" class="form-control" type="text" :value="data.link" readonly>
            <div class="input-group-append">
                <button type="button" class="btn" :class="isCopied ? 'btn-success' : 'btn-primary'" @click="copy()">
                    <i class="fas" :class="isCopied ? 'fa-check' : 'fa-copy'"></i>
                    <template v-if="isCopied">{{ __('messages.referral.copied') }}</template>
                    <template v-else>{{ __('messages.referral.copy') }}</template>
                </button>
            </div>
        </div>
        <div class="share-buttons">
            <button v-if="canShare" type="button" class="btn btn-primary" @click="share()">
                <i class="fas fa-share-alt"></i> {{ __('messages.referral.share') }}
            </button>
            <a class="btn btn-success" :href="data.whatsapp" target="_blank" rel="noopener noreferrer">
                <i class="fab fa-whatsapp"></i> WhatsApp
            </a>
            <a class="btn btn-secondary" :href="data.mail">
                <i class="fas fa-envelope"></i> {{ __('messages.referral.mail') }}
            </a>
        </div>
    </div>
</share-link>
