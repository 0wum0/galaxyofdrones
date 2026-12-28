<push-hint inline-template>
    <div v-if="isVisible" class="news-ticker" v-cloak>
        <a href="#" title="{{ __('messages.push.hint') }}" @click.prevent="open()">
            <img src="{{ App\Game\NewsManager::image('push-alert') }}" alt="">
            <span>
                <small>{{ __('messages.push.plural') }}</small>
                {{ __('messages.push.hint') }}
            </span>
        </a>
        <button type="button" class="close" aria-label="{{ __('messages.cancel') }}" @click="hide()">&times;</button>
    </div>
</push-hint>
