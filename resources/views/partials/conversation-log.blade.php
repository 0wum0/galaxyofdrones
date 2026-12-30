<conversation-log :is-enabled="isEnabled && isSelectedTab('players')"
                  :open-after-hidden="openAfterHidden"
                  url="{{ route('api_message_conversations') }}" inline-template>
    <div v-if="isEnabled">
        <div class="modal-body separator">
            <button type="button" class="btn btn-sm btn-success" @click="write()">
                <i class="fas fa-pen"></i>
                {{ __('messages.message.write') }}
            </button>
        </div>
        <p v-if="isEmpty" class="modal-body separator text-center mb-0">{{ __('messages.mail.no_conversation') }}</p>
        <template v-else>
            <button v-for="item in data.data" :key="item.username" type="button" class="modal-body separator tile mail-item"
                    :class="{new: item.new_count}" @click="write(item.username)">
                <img class="art art-sm" :src="item.avatar" alt="" loading="lazy">
                <span class="mail-main">
                    <strong>@{{ item.username }} <span v-if="item.new_count" class="badge badge-danger">@{{ item.new_count }}</span></strong>
                    <span><template v-if="item.is_own">{{ __('messages.mail.you') }}: </template>@{{ item.text }}</span>
                </span>
                <small>@{{ item.created_at | fromNow }}</small>
            </button>
            @include('partials.pager')
        </template>
    </div>
</conversation-log>
