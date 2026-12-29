{{-- The state of the consent to the ads and the button to take it back. --}}
<ad-consent inline-template>
    <div class="ad-consent">
        <p v-if="isDone" class="highlight-success mb-0" role="status"><i class="fas fa-check"></i> {{ __('messages.ad.withdrawn') }}</p>
        <template v-else-if="isGiven">
            <p class="mb-2">{{ __('messages.ad.given') }}</p>
            <button type="button" class="btn btn-sm btn-warning" @click="withdraw()"><i class="fas fa-ban"></i> {{ __('messages.ad.withdraw') }}</button>
        </template>
        <p v-else class="mb-0">{{ __('messages.ad.not_given') }}</p>
    </div>
</ad-consent>
