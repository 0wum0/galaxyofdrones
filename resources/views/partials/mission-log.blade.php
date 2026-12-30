<completion-log :is-enabled="isEnabled && isSelectedTab('missions') && missions === 'done'"
                url="{{ route('api_mission_log') }}" inline-template>
    <div v-if="isEnabled" class="mission-log">
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.mission_log.empty') }}
            </p>
        </div>
        <template v-else>
            <div v-for="mission_log in data.data" :key="mission_log.id" class="modal-body separator tile mail-item" :class="{new: isNew(mission_log)}">
                <div class="mail-main mail-row">
                    <span v-for="resource in mission_log.resources"
                          class="item item-sm"
                          :class="resource | item('resource')"
                          v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.quantity}">
                        @{{ resource.quantity | number }}
                    </span>
                    <span class="mail-values">
                        <span title="{{ __('validation.attributes.experience') }}"><i class="fas fa-flask"></i> +@{{ mission_log.experience | number }}</span>
                        <span title="{{ __('validation.attributes.energy') }}" class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ mission_log.energy | number }}</span>
                        <span v-if="isNew(mission_log)" class="badge badge-danger">{{ __('messages.mail.new') }}</span>
                    </span>
                </div>
                <small>@{{ mission_log.created_at | fromNow }}</small>
            </div>

            @include('partials.pager')
        </template>
    </div>
</completion-log>
