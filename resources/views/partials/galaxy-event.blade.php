<galaxy-event inline-template>
    <div v-if="running.length" class="galaxy-event" v-cloak>
        <a v-for="event in running" :key="event.id" href="#" :title="`${event.name}: ${event.description}`" @click.prevent="open(event)">
            <img class="art art-sm" :src="event.image" alt="">
            <strong>@{{ event.name }}</strong>
            <small v-if="!event.is_running">{{ __('messages.event.starts') }} @{{ event.starts_at | fromNow }}</small>
            <small v-else>{{ __('messages.event.ends') }} @{{ event.ended_at | fromNow }}</small>
        </a>
    </div>
</galaxy-event>
