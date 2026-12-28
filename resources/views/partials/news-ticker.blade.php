<news-ticker url="{{ route('api_news') }}" inline-template>
    <div v-if="unread.length" class="news-ticker" v-cloak>
        <a href="#" :title="unread[0].title" @click.prevent="open()">
            <img :src="unread[0].image" alt="">
            <span>
                <small>{{ __('messages.news.singular') }}</small>
                @{{ unread[0].title }}
            </span>
        </a>
        <button type="button" class="close" aria-label="{{ __('messages.cancel') }}" @click="hide()">&times;</button>
    </div>
</news-ticker>
