<account-setting v-if="isSelectedTab('profile')" url="{{ route('account_delete') }}" inline-template>
    <form method="post" @submit.prevent="submit()">
        <div class="modal-body separator">
            <button v-if="!isOpen" class="btn btn-sm btn-outline-danger" type="button" @click="isOpen = true">
                <i class="fas fa-user-times"></i>
                {{ __('messages.account.delete') }}
            </button>
            <h5 v-else class="mb-0">{{ __('messages.account.delete') }}</h5>
        </div>
        <template v-if="isOpen">
            <div class="art-banner art-banner-square">
                <img src="{{ App\Game\NewsManager::image('account-delete') }}" alt="">
                <p>{{ __('messages.account.description') }}</p>
            </div>
            <div class="modal-body separator">
                <div class="form-group">
                    <label class="required" for="account-password">
                        {{ __('messages.account.password') }}
                    </label>
                    <input id="account-password"
                           class="form-control form-control-lg"
                           type="password"
                           autocomplete="current-password"
                           v-model="password"
                           required>
                </div>
                <div class="form-check">
                    <label class="form-check-label">
                        <input class="form-check-input" type="checkbox" v-model="isConfirmed" required>
                        {{ __('messages.account.confirm') }}
                    </label>
                </div>
                <p v-if="failure" class="highlight-danger mb-0 mt-3" role="alert">
                    <template v-if="failure === true">{{ __('messages.account.failed') }}</template>
                    <template v-else>@{{ failure }}</template>
                </p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-lg" type="button" :disabled="isSubmitted" @click="isOpen = false">
                    {{ __('messages.account.keep') }}
                </button>
                <button class="btn btn-danger btn-lg flex-fill" type="submit" :disabled="isSubmitted || !isConfirmed || !password">
                    {{ __('messages.account.submit') }}
                </button>
            </div>
        </template>
    </form>
</account-setting>
