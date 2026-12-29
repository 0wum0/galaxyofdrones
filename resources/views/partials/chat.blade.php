@php
    $translations = collect(__('messages.chat'))->only([
        'same', 'failed', 'too_fast', 'translate_fast', 'translate_failed', 'delete_confirm', 'yes', 'no',
    ]);
@endphp
<chat url="{{ url('api/chat') }}"
      :initial='@json(app(App\Game\ChatManager::class)->note(auth()->user()))'
      :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <section class="chat" :class="[`chat-${channel}`, {open: isOpen}]" :style="style" aria-label="{{ __('messages.chat.title') }}">
        <button type="button"
                class="chat-toggle"
                :aria-expanded="isOpen ? 'true' : 'false'"
                :title="isOpen ? '{{ __('messages.chat.close') }}' : '{{ __('messages.chat.open') }}'"
                :aria-label="isOpen ? '{{ __('messages.chat.close') }}' : '{{ __('messages.chat.open') }}'"
                @click="toggle()">
            <span v-if="unread.global" class="chat-count global" title="{{ __('messages.chat.global') }}">@{{ label(unread.global) }}</span>
            <i class="fas fa-chevron-up"></i>
            <span v-if="unread.alliance" class="chat-count alliance" title="{{ __('messages.chat.alliance') }}">@{{ label(unread.alliance) }}</span>
        </button>
        <div class="chat-panel">
            <div class="chat-frame" style="--chat-image: url('{{ App\Game\NewsManager::image('banner-chat') }}')">
                <header class="chat-head">
                    <button v-for="(title, name) in {global: '{{ __('messages.chat.global') }}', alliance: '{{ __('messages.chat.alliance') }}'}"
                            :key="name"
                            type="button"
                            class="chat-tab"
                            :class="[name, {active: channel === name}]"
                            :aria-pressed="channel === name ? 'true' : 'false'"
                            @click="select(name)">
                        <i class="fas" :class="name === 'global' ? 'fa-satellite-dish' : 'fa-handshake'"></i>
                        @{{ title }}
                        <span v-if="unread[name]" class="chat-count" :class="name">@{{ label(unread[name]) }}</span>
                    </button>
                    <span class="chat-wave" aria-hidden="true"><i v-for="bar in 14" :key="bar"></i></span>
                    <span class="chat-online"><i></i> @{{ online | number }} {{ __('messages.chat.online') }}</span>
                </header>
                <div v-if="isLonely" class="chat-empty">
                    <img src="{{ App\Game\NewsManager::image('news-alliance') }}" alt="">
                    <p>{{ __('messages.chat.no_alliance') }}</p>
                    <button type="button" class="btn btn-primary" @click="openAlliance()">{{ __('messages.chat.find_alliance') }}</button>
                </div>
                <div v-show="!isLonely" ref="list" class="chat-list" tabindex="0" role="log" @scroll.passive="handleScroll()">
                    <button v-if="room.hasMore" type="button" class="chat-more" @click="fetchOlder()">
                        <i class="fas fa-angle-double-up"></i> {{ __('messages.chat.more') }}
                    </button>
                    <div v-if="room.isLoaded && !room.messages.length" class="chat-empty">
                        <img src="{{ App\Game\NewsManager::image('chat') }}" alt="">
                        <p>{{ __('messages.chat.empty') }}</p>
                    </div>
                    <template v-for="item in room.messages">
                        <p v-if="item.event" :key="item.id" class="chat-event">
                            <time>@{{ time(item.created_at) }}</time> @{{ item.event }}
                        </p>
                        <article v-else :key="item.id" class="chat-line" :class="{own: item.is_own}">
                            <img :src="item.avatar" alt="" loading="lazy">
                            <div class="chat-body">
                                <div class="chat-name">
                                    <button type="button" :disabled="!item.username" @click="openUser(item.username)">@{{ item.username || '–' }}</button>
                                    <span v-if="item.tag" class="chat-tag">[@{{ item.tag }}]</span>
                                    <span v-if="item.role === 'admin'" class="chat-role">{{ __('messages.team.admin') }}</span>
                                    <span v-else-if="item.role" class="chat-role">{{ __('messages.team.moderator') }}</span>
                                    <time>@{{ time(item.created_at) }}</time>
                                </div>
                                <p>@{{ item.isTranslated ? item.translation : item.message }}</p>
                                <small v-if="item.isTranslating"><i class="fas fa-circle-notch fa-spin"></i> {{ __('messages.chat.translating') }}</small>
                                <small v-else-if="item.isTranslated"><i class="fas fa-language"></i> {{ __('messages.chat.translated') }}</small>
                                <small v-else-if="item.note" role="status">@{{ item.note }}</small>
                            </div>
                            <div class="chat-actions">
                                <button v-if="canTranslate && !item.is_own"
                                        type="button"
                                        class="translate"
                                        :class="{active: item.isTranslated}"
                                        :title="item.isTranslated ? '{{ __('messages.chat.original') }}' : '{{ __('messages.chat.translate') }}'"
                                        :aria-label="item.isTranslated ? '{{ __('messages.chat.original') }}' : '{{ __('messages.chat.translate') }}'"
                                        @click="translate(item)">
                                    <i class="fas fa-language"></i>
                                </button>
                                <button v-if="!item.is_own && item.username" type="button" title="{{ __('messages.report.title') }}" aria-label="{{ __('messages.report.title') }}" @click="report(item)">
                                    <i class="fas fa-flag"></i>
                                </button>
                                <button v-if="item.can_delete" type="button" title="{{ __('messages.chat.delete') }}" aria-label="{{ __('messages.chat.delete') }}" @click="remove(item)">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </article>
                    </template>
                </div>
                <button v-if="isAway && !isLonely" type="button" class="chat-down" @click="scrollDown()">
                    <i class="fas fa-arrow-down"></i> {{ __('messages.chat.down') }}
                </button>
                <p v-if="error || isFailed" class="chat-error" role="alert">@{{ error || translations.failed }}</p>
                <form v-show="!isLonely" class="chat-form" @submit.prevent="send()">
                    <span aria-hidden="true">&gt;_</span>
                    <input ref="input"
                           type="text"
                           v-model="room.draft"
                           maxlength="{{ App\Game\ChatManager::MAX_LENGTH }}"
                           autocomplete="off"
                           enterkeyhint="send"
                           :placeholder="channel === 'global' ? '{{ __('messages.chat.placeholder.global') }}' : '{{ __('messages.chat.placeholder.alliance') }}'"
                           :aria-label="channel === 'global' ? '{{ __('messages.chat.placeholder.global') }}' : '{{ __('messages.chat.placeholder.alliance') }}'">
                    <button type="submit" :disabled="isSubmitted || !room.draft.trim()" title="{{ __('messages.chat.send') }}" aria-label="{{ __('messages.chat.send') }}">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </form>
            </div>
        </div>
    </section>
</chat>
