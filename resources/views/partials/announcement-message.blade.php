{{-- What is new in the game with all explanations. --}}
<div v-else-if="message.announcement" :key="message.id" :ref="`message-${message.id}`" class="modal-body separator tile mail-item" :class="{new: isNew(message)}">
    <img class="art art-sm" :src="message.announcement.image" alt="">
    <div class="mail-main">
        <strong>
            <span v-text="message.announcement.title"></span>
            <span v-if="isNew(message)" class="badge badge-danger">{{ __('messages.mail.new') }}</span>
        </strong>
        <span>{{ __('messages.updates.from') }}</span>
        <button type="button" class="btn btn-sm" :class="isOpen(message) ? 'btn-link' : 'btn-success'" @click="toggle(message)">
            <template v-if="isOpen(message)">{{ __('messages.mail.less') }}</template>
            <template v-else><i class="fas fa-book-open"></i> {{ __('messages.updates.open') }}</template>
        </button>
    </div>
    <small>@{{ message.created_at | fromNow }}</small>
    <div v-if="isOpen(message)" class="mail-full announcement-full">
        <div class="announcement-hero" :style="{backgroundImage: `url('${message.announcement.image}')`}">
            <h3 v-text="message.announcement.title"></h3>
        </div>
        <p class="announcement-intro" v-text="message.announcement.intro"></p>
        <article v-for="(entry, index) in message.announcement.entries" :key="index" :class="`is-${entry.badge}`">
            <img :src="entry.image" alt="" loading="lazy">
            <div>
                <h5>
                    <span v-text="entry.title"></span>
                    @include('partials.announcement-badge')
                </h5>
                <p v-text="entry.detail"></p>
                <button v-if="entry.event" type="button" class="btn btn-sm btn-outline-primary" @click="openWindow(entry.event)">
                    {{ __('messages.updates.try') }} <i class="fas fa-angle-right"></i>
                </button>
            </div>
        </article>
        <p v-if="message.announcement.outro" class="announcement-outro" v-text="message.announcement.outro"></p>
    </div>
</div>
