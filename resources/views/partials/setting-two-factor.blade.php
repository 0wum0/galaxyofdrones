<two-factor-setting v-if="isSelectedTab('profile')"
                    url="{{ route('two_factor_setting') }}"
                    :is-active="user.has_two_factor"
                    inline-template>
    <form method="post" class="two-factor" @submit.prevent="submit()">
        <div class="modal-body separator two-factor-head">
            <img class="art" src="{{ App\Game\NewsManager::image('two-factor') }}" alt="">
            <div>
                <h5>{{ __('messages.two_factor.title') }}</h5>
                <p v-if="isDone" class="highlight-success mb-0"><i class="fas fa-check-circle"></i> {{ __('messages.two_factor.active') }}</p>
                <p v-else class="mb-0">{{ __('messages.two_factor.description') }}</p>
                <div v-if="!step" class="two-factor-buttons">
                    <button v-if="!isDone" class="btn btn-sm btn-success" type="button" @click="open('password')">{{ __('messages.two_factor.enable') }}</button>
                    <template v-else>
                        <button class="btn btn-sm btn-primary" type="button" @click="open('renew')">{{ __('messages.two_factor.renew') }}</button>
                        <button class="btn btn-sm btn-secondary" type="button" @click="open('disable')">{{ __('messages.two_factor.disable') }}</button>
                    </template>
                </div>
            </div>
        </div>
        <div v-if="step === 'codes'" class="modal-body separator">
            <h5>{{ __('messages.two_factor.codes') }}</h5>
            <p>{{ __('messages.two_factor.codes_text') }}</p>
            <ul class="two-factor-codes">
                <li v-for="item in codes" :key="item">@{{ item }}</li>
            </ul>
            <div class="two-factor-buttons">
                <button class="btn btn-sm btn-primary" type="button" @click="copy(codes.join('\n'))">
                    <span v-if="isCopied">{{ __('messages.two_factor.copied') }}</span>
                    <span v-else>{{ __('messages.two_factor.copy') }}</span>
                </button>
                <button class="btn btn-sm btn-success" type="button" @click="close()">{{ __('messages.two_factor.saved') }}</button>
            </div>
        </div>
        <div v-else-if="step" class="modal-body separator">
            <template v-if="step === 'scan'">
                <p>{{ __('messages.two_factor.scan') }}</p>
                <div class="two-factor-scan">
                    <div class="two-factor-image" v-html="image"></div>
                    <div>
                        <p class="mb-1">{{ __('messages.two_factor.manual') }}</p>
                        <code>@{{ groups }}</code>
                        <div class="two-factor-buttons">
                            <a class="btn btn-sm btn-primary" :href="address">{{ __('messages.two_factor.open') }}</a>
                            <button class="btn btn-sm btn-secondary" type="button" @click="copy(secret)">
                                <span v-if="isCopied">{{ __('messages.two_factor.copied') }}</span>
                                <span v-else>{{ __('messages.two_factor.copy') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
            <div class="two-factor-fields">
                <div v-if="needsPassword" class="form-group">
                    <label for="two-factor-password">{{ __('messages.two_factor.password') }}</label>
                    <input id="two-factor-password" class="form-control" type="password" autocomplete="current-password" v-model="password" required>
                </div>
                <div v-if="step !== 'password'" class="form-group">
                    <label for="two-factor-code">{{ __('messages.two_factor.code') }}</label>
                    <input id="two-factor-code" class="form-control" type="text" maxlength="30" autocomplete="one-time-code"
                           autocapitalize="none" placeholder="123456" v-model="code" required>
                </div>
            </div>
            <p v-if="failure" class="highlight-danger" role="alert">
                <template v-if="failure === true">{{ __('messages.two_factor.failed') }}</template>
                <template v-else>@{{ failure }}</template>
            </p>
            <div class="two-factor-buttons">
                <button class="btn btn-sm btn-success" type="submit" :disabled="isSubmitted">{{ __('messages.two_factor.next') }}</button>
                <button class="btn btn-sm btn-secondary" type="button" :disabled="isSubmitted" @click="close()">{{ __('messages.cancel') }}</button>
            </div>
        </div>
    </form>
</two-factor-setting>
