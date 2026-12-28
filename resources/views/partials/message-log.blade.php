<message-log :is-enabled="isEnabled && isSelectedTab('message-log')"
             :open-after-hidden="openAfterHidden"
             url="{{ route('api_message') }}" inline-template>
    <div v-if="isEnabled" class="message-log">
        <div class="modal-body separator message-bar">
            <div class="btn-group" role="group">
                @foreach (['' => 'all', 'player' => 'players', 'mission' => 'missions'] as $type => $label)
                    <button type="button" class="btn btn-sm"
                            :class="type === '{{ $type }}' ? 'btn-primary' : 'btn-outline-primary'"
                            @click="selectType('{{ $type }}')">
                        {{ __("messages.message.{$label}") }}
                    </button>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-success" @click="sendMessage('')">
                <i class="fas fa-pen"></i>
                {{ __('messages.message.write') }}
            </button>
        </div>
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.message.empty') }}
            </p>
        </div>
        <template v-else>
            <template v-for="message in data.data">
                <div v-if="message.sender" :key="message.id" class="modal-body separator">
                    <div class="message-head">
                        <strong>
                            <i class="fas fa-user"></i>
                            <a href="#" @click.prevent="openUser(message.sender.username)">@{{ message.sender.username }}</a>
                        </strong>
                        <small>@{{ message.created_at | fromNow }}</small>
                    </div>
                    <p class="message-text" v-html="message.message"></p>
                    <button v-if="!message.sender.is_own"
                            class="btn btn-sm btn-success"
                            :disabled="message.sender.is_blocked || message.sender.is_blocked_by"
                            @click="sendMessage(message.sender.username)">
                        <i class="fas fa-reply"></i>
                        {{ __('messages.message.reply') }}
                    </button>
                    <button v-if="!message.sender.is_own"
                            type="button"
                            class="btn btn-sm btn-link"
                            @click="report(message)">
                        <i class="fas fa-flag"></i>
                        {{ __('messages.report.title') }}
                    </button>
                </div>
                <div v-else :key="message.id" class="modal-body separator">
                    <div class="message-head">
                        <strong>
                            <i class="fas fa-satellite-dish"></i>
                            <template v-if="message.mission">{{ __('messages.mission.center') }}</template>
                            <template v-else>{{ __('messages.message.system') }}</template>
                        </strong>
                        <small>@{{ message.created_at | fromNow }}</small>
                    </div>
                    <template v-if="message.mission">
                        <h5>{{ __('messages.mission.new') }}</h5>
                        <ul class="message-goals">
                            <li v-for="resource in message.mission.resources" :class="{'highlight-success': resource.is_complete}">
                                <i class="fas" :class="resource.is_complete ? 'fa-check' : 'fa-angle-right'"></i>
                                @{{ resource.name }}:
                                @{{ resource.delivered | number }} / @{{ resource.quantity | number }}
                                {{ __('messages.mission.delivered') }}
                            </li>
                        </ul>
                        <p>
                            <i class="fas fa-flask"></i> +@{{ message.mission.experience | number }}
                            <span class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ message.mission.energy | number }}</span>
                            <span><i class="far fa-clock"></i> @{{ message.mission.ended_at | fromNow }}</span>
                        </p>
                        <p v-if="message.mission.is_completable" class="highlight-success">
                            {{ __('messages.mission.ready') }}
                        </p>
                    </template>
                    <p v-if="!message.mission || !message.mission.is_completable" class="message-text" v-html="message.message"></p>
                    <button v-if="message.mission" class="btn btn-sm btn-success" @click="openMission()">
                        <i class="fas fa-rocket"></i>
                        {{ __('messages.mission.open') }}
                    </button>
                </div>
            </template>

            @include('partials.pager')
        </template>
    </div>
</message-log>
