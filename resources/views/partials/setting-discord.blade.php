<discord-setting v-if="isSelectedTab('discord')" url="{{ route('api_discord') }}" inline-template>
    <form method="post" @submit.prevent="save()">
        <div class="art-banner art-banner-square">
            <img src="{{ App\Game\NewsManager::image('news-discord') }}" alt="">
            <p>{{ __('messages.discord.description') }}</p>
        </div>
        <div v-if="data" class="modal-body separator">
            <p v-if="data.is_connected" class="highlight-success">
                <i class="fas fa-check"></i>
                {{ __('messages.discord.is_connected') }}
            </p>
            <div class="form-group">
                <label for="discord-webhook">{{ __('messages.discord.webhook') }}</label>
                <input id="discord-webhook"
                       class="form-control form-control-lg"
                       type="password"
                       autocomplete="off"
                       v-model="webhook"
                       :required="!data.is_connected"
                       :placeholder="data.is_connected ? '{{ __('messages.discord.keep') }}' : 'https://discord.com/api/webhooks/…'">
            </div>
            @foreach (App\Game\DiscordManager::TYPES as $type => $image)
                <div class="form-check mb-2">
                    <label class="form-check-label">
                        <input class="form-check-input" type="checkbox" value="{{ $type }}" v-model="data.types">
                        {{ __("messages.discord.types.{$type}") }}
                    </label>
                </div>
            @endforeach
        </div>
        <div v-if="isSaved || failure" class="modal-body separator">
            <p v-if="isSaved" class="highlight-success mb-0" role="status">{{ __('messages.discord.saved') }}</p>
            <p v-else class="highlight-danger mb-0" role="alert">
                <template v-if="failure === true">{{ __('messages.discord.failed') }}</template>
                <template v-else>@{{ failure }}</template>
            </p>
        </div>
        <div v-if="data" class="modal-footer">
            <button v-if="data.is_connected" class="btn btn-danger btn-lg" type="button" :disabled="isSubmitted" @click="disconnect()">
                {{ __('messages.discord.disconnect') }}
            </button>
            <button class="btn btn-primary btn-lg flex-fill" type="submit" :disabled="isSubmitted">
                <template v-if="data.is_connected">{{ __('messages.save') }}</template>
                <template v-else>{{ __('messages.discord.connect') }}</template>
            </button>
        </div>
    </form>
</discord-setting>
