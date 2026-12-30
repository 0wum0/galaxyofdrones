<message-log :is-enabled="isEnabled && {!! $tab !!}"
             :open-after-hidden="openAfterHidden"
             @if ($type === 'system') :target="target" @endif
             url="{{ route('api_message', ['type' => $type]) }}" inline-template>
    <div v-if="isEnabled" class="message-log">
        <p v-if="isEmpty" class="modal-body separator text-center mb-0">{{ __($empty) }}</p>
        <template v-else>
            <template v-for="message in data.data">
                @if ($type !== 'mission')
                    <div v-if="message.type === 'welcome'" :key="message.id" class="modal-body separator tile mail-item" :class="{new: isNew(message)}">
                        <img class="art art-sm" src="{{ App\Game\NewsManager::image('faq-start') }}" alt="">
                        <div class="mail-main">
                            <strong>
                                {{ __('messages.welcome.title', ['name' => auth()->user()->username]) }}
                                <span v-if="isNew(message)" class="badge badge-danger">{{ __('messages.mail.new') }}</span>
                            </strong>
                            <span>{{ __('messages.welcome.from') }}</span>
                            <button v-if="!isOpen(message)" type="button" class="btn btn-sm btn-success" @click="toggle(message)">
                                <i class="fas fa-envelope-open-text"></i> {{ __('messages.welcome.open') }}
                            </button>
                        </div>
                        <small>@{{ message.created_at | fromNow }}</small>
                        <div v-if="isOpen(message)" class="mail-full">@include('partials.welcome')</div>
                    </div>
                    @if ($type === 'system')
                        @include('partials.announcement-message')
                    @endif
                    <div v-else :key="message.id" class="modal-body separator tile mail-item" :class="{new: isNew(message)}">
                        <i class="fas fa-fw {{ $type === 'spy' ? 'fa-broadcast-tower' : 'fa-satellite-dish' }}"></i>
                        <div class="mail-main">
                            <div class="message-text" :class="{'mail-short': isLong(message) && !isOpen(message)}" v-html="message.message"></div>
                            <button v-if="isLong(message)" type="button" class="btn btn-sm btn-link" :aria-expanded="isOpen(message) ? 'true' : 'false'" @click="toggle(message)">
                                <template v-if="isOpen(message)">{{ __('messages.mail.less') }}</template>
                                <template v-else>{{ __('messages.mail.more') }}</template>
                            </button>
                        </div>
                        <small><span v-if="isNew(message)" class="badge badge-danger">{{ __('messages.mail.new') }}</span> @{{ message.created_at | fromNow }}</small>
                    </div>
                @else
                    <div :key="message.id" class="modal-body separator tile mail-item" :class="{new: isNew(message)}">
                        <i class="fas fa-fw fa-clipboard-list"></i>
                        <div class="mail-main">
                            <strong>
                                {{ __('messages.mission.new') }}
                                <span v-if="isNew(message)" class="badge badge-danger">{{ __('messages.mail.new') }}</span>
                            </strong>
                            <template v-if="message.mission">
                                <ul class="message-goals">
                                    <li v-for="resource in message.mission.resources" :class="{'highlight-success': resource.is_complete}">
                                        <i class="fas" :class="resource.is_complete ? 'fa-check' : 'fa-angle-right'"></i>
                                        @{{ resource.name }}:
                                        @{{ resource.delivered | number }} / @{{ resource.quantity | number }}
                                        {{ __('messages.mission.delivered') }}
                                    </li>
                                </ul>
                                <p class="mail-values">
                                    <span><i class="fas fa-flask"></i> +@{{ message.mission.experience | number }}</span>
                                    <span class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ message.mission.energy | number }}</span>
                                    <span><i class="far fa-clock"></i> @{{ message.mission.ended_at | fromNow }}</span>
                                </p>
                                <p v-if="message.mission.is_completable" class="highlight-success">{{ __('messages.mission.ready') }}</p>
                            </template>
                            <div v-if="!message.mission || (!message.mission.is_completable && isOpen(message))" class="message-text" v-html="message.message"></div>
                            <div v-if="message.mission">
                                <button type="button" class="btn btn-sm btn-success" @click="openMission()">
                                    <i class="fas fa-rocket"></i> {{ __('messages.mission.open') }}
                                </button>
                                <button v-if="!message.mission.is_completable" type="button" class="btn btn-sm btn-link" :aria-expanded="isOpen(message) ? 'true' : 'false'" @click="toggle(message)">
                                    <i class="fas fa-question-circle"></i> {{ __('messages.task.guide.explain') }}
                                </button>
                            </div>
                        </div>
                        <small>@{{ message.created_at | fromNow }}</small>
                    </div>
                @endif
            </template>

            @include('partials.pager')
        </template>
    </div>
</message-log>
