<completion-log :is-enabled="isEnabled && isSelectedTab('expeditions')"
                url="{{ route('api_expedition_log') }}" inline-template>
    <div v-if="isEnabled" class="expedition-log">
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.expedition_log.empty') }}
            </p>
        </div>
        <template v-else>
            <div v-for="expedition_log in data.data" :key="expedition_log.id" class="modal-body separator tile mail-item" :class="{new: isNew(expedition_log)}">
                <div class="mail-main mail-row">
                    <span class="item item-sm star">
                        @{{ expedition_log.star }}
                    </span>
                    <span v-for="unit in expedition_log.units"
                          class="item item-sm"
                          :class="unit | item('unit')"
                          v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.quantity}">
                        @{{ unit.quantity | number }}
                    </span>
                    <span class="mail-values">
                        <span title="{{ __('validation.attributes.experience') }}"><i class="fas fa-flask"></i> +@{{ expedition_log.experience | number }}</span>
                        <span title="{{ __('messages.solarion.name') }}" class="highlight-warning"><i class="far fa-sun"></i> +@{{ expedition_log.solarion | number }}</span>
                        <span v-if="isNew(expedition_log)" class="badge badge-danger">{{ __('messages.mail.new') }}</span>
                    </span>
                </div>
                <small>@{{ expedition_log.created_at | fromNow }}</small>
            </div>

            @include('partials.pager')
        </template>
    </div>
</completion-log>
