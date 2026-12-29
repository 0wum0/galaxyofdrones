@php
    $translations = collect(__('messages.chat'))->only([
        'same', 'failed', 'elsewhere', 'gone', 'too_fast', 'translate_fast', 'translate_failed', 'delete_confirm', 'yes', 'no',
    ]);
@endphp
<chat url="{{ url('api/chat') }}"
      message-url="{{ route('api_message_store') }}"
      username="{{ auth()->user()->username }}"
      :initial='@json(app(App\Game\ChatManager::class)->note(auth()->user()))'
      :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <section class="chat" :class="[`chat-${channel}`, {open: isOpen}]" :style="style" aria-label="{{ __('messages.chat.title') }}">
        <button type="button"
                class="chat-toggle"
                :aria-expanded="isOpen ? 'true' : 'false'"
                :title="isOpen ? '{{ __('messages.chat.close') }}' : '{{ __('messages.chat.open') }}'"
                :aria-label="isOpen ? '{{ __('messages.chat.close') }}' : '{{ __('messages.chat.open') }}'"
                @click="toggle()">
            <span v-if="unread.global" class="chat-count global" title="{{ __('messages.chat.global') }}">@{{ label('global') }}</span>
            <i class="fas fa-chevron-up"></i>
            <span v-if="unread.alliance" class="chat-count alliance" title="{{ __('messages.chat.alliance') }}">@{{ label('alliance') }}</span>
            <span v-if="unread.private" class="chat-count private" title="{{ __('messages.chat.private') }}">@{{ label('private') }}</span>
        </button>
        <div class="chat-panel">
            <div class="chat-frame" style="--chat-image: url('{{ App\Game\NewsManager::image('banner-chat') }}')">
                <header class="chat-head">
                    <button v-for="(title, name) in {global: '{{ __('messages.chat.global') }}', alliance: '{{ __('messages.chat.alliance') }}', private: '{{ __('messages.chat.private') }}'}"
                            :key="name"
                            type="button"
                            class="chat-tab"
                            :class="[name, {active: channel === name}]"
                            :aria-pressed="channel === name ? 'true' : 'false'"
                            @click="select(name)">
                        <i class="fas" :class="{global: 'fa-satellite-dish', alliance: 'fa-handshake', private: 'fa-envelope'}[name]"></i>
                        @{{ title }}
                        <span v-if="unread[name]" class="chat-count" :class="name">@{{ label(name) }}</span>
                    </button>
                    <span class="chat-wave" aria-hidden="true"><i v-for="bar in 14" :key="bar"></i></span>
                    <span class="chat-online"><i></i> @{{ online | number }} <span>{{ __('messages.chat.online') }}</span></span>
                </header>
                <div v-if="isLonely" class="chat-empty">
                    <img src="{{ App\Game\NewsManager::image('news-alliance') }}" alt="">
                    <p>{{ __('messages.chat.no_alliance') }}</p>
                    <button type="button" class="btn btn-primary" @click="openAlliance()">{{ __('messages.chat.find_alliance') }}</button>
                </div>
                <div v-if="isList" class="chat-list chat-people">
                    <label class="chat-search">
                        <i class="fas fa-search"></i>
                        <input type="text" v-model="search" maxlength="20" autocomplete="off" placeholder="{{ __('messages.chat.search') }}" aria-label="{{ __('messages.chat.search') }}">
                    </label>
                    <button v-for="name in found" :key="name" type="button" class="chat-person" @click="openPartner(name)">
                        <i class="fas fa-user-plus"></i> <strong>@{{ name }}</strong>
                    </button>
                    <template v-if="!search.trim()">
                        <button v-for="item in conversations" :key="item.id" type="button" class="chat-person" @click="openPartner(item.username)">
                            <img :src="item.avatar" alt="" loading="lazy">
                            <span>
                                <strong>@{{ item.username }}</strong> <time>@{{ time(item.created_at) }}</time><br>
                                <span class="chat-preview"><i v-if="item.is_own" class="fas fa-reply"></i> @{{ item.text }}</span>
                            </span>
                            <span v-if="item.new_count" class="chat-count private">@{{ item.new_count }}</span>
                        </button>
                        <div v-if="isListed && !conversations.length" class="chat-empty">
                            <img src="{{ App\Game\NewsManager::image('push-message') }}" alt="">
                            <p>{{ __('messages.chat.no_private') }}</p>
                        </div>
                    </template>
                    <p v-else-if="!found.length" class="chat-event">{{ __('messages.chat.no_player') }}</p>
                </div>
                <div v-if="channel === 'private' && partner" class="chat-partner">
                    <button type="button" title="{{ __('messages.chat.back') }}" aria-label="{{ __('messages.chat.back') }}" @click="leavePartner()"><i class="fas fa-arrow-left"></i></button>
                    <button type="button" @click="openUser(partner)">@{{ partner }}</button>
                </div>
                <div v-show="!isLonely && !isList" ref="list" class="chat-list" tabindex="0" role="log" @scroll.passive="handleScroll()">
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
                            <img v-if="item.avatar" :class="item.frame && `frame-${item.frame}`" :src="item.avatar" alt="" loading="lazy">
                            <div class="chat-body">
                                <div class="chat-name">
                                    <button type="button" :disabled="!item.username" @click="openUser(item.username)">@{{ item.username || '–' }}</button>
                                    <span v-if="item.tag" class="chat-tag">[@{{ item.tag }}]</span>
                                    <span v-if="item.role === 'admin'" class="chat-role">{{ __('messages.team.admin') }}</span>
                                    <span v-else-if="item.role" class="chat-role">{{ __('messages.team.moderator') }}</span>
                                    <time>@{{ time(item.created_at) }}</time>
                                </div>
                                <p v-if="item.message"><span v-for="part in parts(item.isTranslated ? item.translation : item.message)" :class="{'chat-mention': part.name, 'is-me': isMe(part.name)}">@{{ part.text }}</span></p>
                                <small v-if="item.isTranslating"><i class="fas fa-circle-notch fa-spin"></i> {{ __('messages.chat.translating') }}</small>
                                <small v-else-if="item.isTranslated"><i class="fas fa-language"></i> {{ __('messages.chat.translated') }}</small>
                                <small v-else-if="item.note" role="status">@{{ item.note }}</small>
                                <button v-if="item.link" type="button" class="chat-link" :class="item.link.type" @click="follow(item.link)">
                                    <i v-if="item.link.type === 'battle'" class="fas fa-play"></i>
                                    <span v-else class="item item-sm" :class="item.link.item | item(item.link.kind)"></span>
                                    <span>
                                        <strong>@{{ item.link.title }}</strong><br>
                                        <i v-if="item.link.type === 'planet'" class="fas fa-map-marker-alt"></i> @{{ item.link.text }}
                                    </span>
                                    <i class="fas fa-chevron-right"></i>
                                </button>
                                <div v-if="item.reactions.length" class="chat-reactions">
                                    <button v-for="reaction in item.reactions" :key="reaction.emoji" type="button" :class="{active: reaction.is_own}" :aria-pressed="reaction.is_own ? 'true' : 'false'" @click="react(item, reaction.emoji)">
                                        @{{ reaction.emoji }} @{{ reaction.count }}
                                    </button>
                                </div>
                                <div v-if="isMenu(item, 'react')" class="chat-menu">
                                    @foreach (App\Game\ChatManager::REACTIONS as $emoji)
                                        <button type="button" class="chat-emoji" @click="react(item, '{{ $emoji }}')">{{ $emoji }}</button>
                                    @endforeach
                                </div>
                                <div v-if="isMenu(item, 'more')" class="chat-menu">
                                    <button v-if="!item.is_own && channel !== 'private'" type="button" @click="reply(item)"><i class="fas fa-reply"></i> {{ __('messages.chat.reply') }}</button>
                                    <button v-if="!item.is_own" type="button" @click="report(item)"><i class="fas fa-flag"></i> {{ __('messages.report.title') }}</button>
                                    <button v-if="item.can_delete" type="button" @click="remove(item)"><i class="fas fa-trash-alt"></i> {{ __('messages.chat.delete') }}</button>
                                </div>
                            </div>
                            <div class="chat-actions">
                                <button v-if="channel !== 'private' && item.message"
                                        type="button"
                                        class="translate"
                                        :class="{active: item.isTranslated}"
                                        :title="item.isTranslated ? '{{ __('messages.chat.original') }}' : '{{ __('messages.chat.translate') }}'"
                                        :aria-label="item.isTranslated ? '{{ __('messages.chat.original') }}' : '{{ __('messages.chat.translate') }}'"
                                        @click="translate(item)">
                                    <i class="fas fa-language"></i>
                                </button>
                                <button v-if="channel !== 'private'" type="button" title="{{ __('messages.chat.react') }}" aria-label="{{ __('messages.chat.react') }}" @click="toggleMenu(item, 'react')">
                                    <i class="far fa-smile"></i>
                                </button>
                                <button v-if="item.can_delete || !item.is_own" type="button" title="{{ __('messages.chat.menu') }}" aria-label="{{ __('messages.chat.menu') }}" @click="toggleMenu(item, 'more')">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                            </div>
                        </article>
                    </template>
                </div>
                <button v-if="isAway && !isLonely && !isList" type="button" class="chat-down" @click="scrollDown()">
                    <i class="fas fa-arrow-down"></i> {{ __('messages.chat.down') }}
                </button>
                <p v-if="error || isFailed" class="chat-error" role="alert">@{{ error || translations.failed }}</p>
                <div v-if="names.length" class="chat-menu chat-bar">
                    <button v-for="name in names" :key="name" type="button" @click="complete(name)">@@{{ name }}</button>
                </div>
                <div v-if="isAttaching && !isLonely && !isList" class="chat-menu chat-bar">
                    <button v-if="planet" type="button" @click="attachPlanet()"><i class="fas fa-globe"></i> {{ __('messages.chat.link.planet') }}</button>
                    <button type="button" @click="pick('mailbox-click', 'battles')"><i class="fas fa-crosshairs"></i> {{ __('messages.chat.link.battle') }}</button>
                    <button type="button" @click="pick('market-click')"><i class="fas fa-store"></i> {{ __('messages.chat.link.offer') }}</button>
                </div>
                <div v-if="link" class="chat-menu chat-bar chat-chip">
                    <span><i class="fas fa-paperclip"></i> @{{ link.title }}</span>
                    <span v-if="isLonely || isList">{{ __('messages.chat.link.choose') }}</span>
                    <button type="button" title="{{ __('messages.chat.link.remove') }}" aria-label="{{ __('messages.chat.link.remove') }}" @click="link = null"><i class="fas fa-times"></i></button>
                </div>
                <form v-show="!isLonely && !isList" class="chat-form" @submit.prevent="send()">
                    <button type="button" class="chat-attach" :aria-expanded="isAttaching ? 'true' : 'false'" title="{{ __('messages.chat.link.add') }}" aria-label="{{ __('messages.chat.link.add') }}" @click="isAttaching = !isAttaching">
                        <i class="fas fa-paperclip"></i>
                    </button>
                    <span aria-hidden="true">&gt;_</span>
                    <input ref="input"
                           type="text"
                           v-model="room.draft"
                           maxlength="{{ App\Game\ChatManager::MAX_LENGTH }}"
                           autocomplete="off"
                           enterkeyhint="send"
                           :placeholder="{global: '{{ __('messages.chat.placeholder.global') }}', alliance: '{{ __('messages.chat.placeholder.alliance') }}', private: '{{ __('messages.chat.placeholder.private') }}'}[channel]"
                           :aria-label="{global: '{{ __('messages.chat.placeholder.global') }}', alliance: '{{ __('messages.chat.placeholder.alliance') }}', private: '{{ __('messages.chat.placeholder.private') }}'}[channel]">
                    <button type="submit" :disabled="isSubmitted || (!room.draft.trim() && !link)" title="{{ __('messages.chat.send') }}" aria-label="{{ __('messages.chat.send') }}">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </form>
            </div>
        </div>
    </section>
</chat>
