<galaxy-event inline-template>
    <div v-if="running.length" class="galaxy-event" v-cloak>
        <a v-for="event in running" :key="event.id" href="#" :title="event.description" @click.prevent="open()">
            <i class="fas" :class="event.icon"></i>
            <strong>@{{ event.name }}</strong>
            <small>{{ __('messages.event.ends') }} @{{ event.ended_at | fromNow }}</small>
        </a>
    </div>
</galaxy-event>
