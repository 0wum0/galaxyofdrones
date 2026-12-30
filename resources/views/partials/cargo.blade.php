<cargo :is-enabled="isEnabled && isSelectedTab('cargo')"
       url="{{ route('api_mission') }}"
       store-url="{{ route('api_mission_store', '__mission__') }}" inline-template>
    <div v-if="isEnabled" class="cargo">
        <div class="cargo-summary modal-body separator text-center">
            <h6>{{ __('messages.movement.on_mothership') }}</h6>
            <span v-for="resource in data.resources"
                  class="item item-sm"
                  :class="resource | item('resource')"
                  v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.quantity}">
                @{{ resource.quantity | number }}
            </span>
            <span class="item item-sm solarion"
                  v-popover="{placement: 'top', trigger: 'hover', title: '{{ __('messages.solarion.name') }}', content: data.solarion}">
                @{{ data.solarion | number }}
            </span>
        </div>
        <div class="cargo-summary modal-body separator text-center">
            <h6>{{ __('messages.movement.on_capital') }}</h6>
            <span v-for="resource in data.resources"
                  class="item item-sm"
                  :class="resource | item('resource')"
                  v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.planet_quantity}">
                @{{ resource.planet_quantity | number }}
            </span>
            <p class="summary-hint">{{ __('messages.movement.cargo_hint') }}</p>
        </div>
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.mission.empty') }}
            </p>
        </div>
        <completion v-else v-for="mission in data.missions"
                    :key="mission.id"
                    :completion="mission"
                    :available="available"
                    :is-completable="isCompletable"
                    :store="store" inline-template>
            <div class="modal-body separator">
                <div class="completion">
                    <div class="completion-head">
                        <span class="completion-time"><i class="far fa-clock"></i> @{{ remaining | timer }}</span>
                        <span class="completion-reward">
                            <span v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.experience') }}'}">
                                <i class="fas fa-flask"></i> @{{ completion.experience | number | sign(completion.experience) }}
                            </span>
                            <span class="highlight-warning" v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.energy') }}'}">
                                <i class="fas fa-bolt"></i> @{{ completion.energy | number | sign(completion.energy) }}
                            </span>
                        </span>
                    </div>
                    <ul class="completion-goals">
                        <li v-for="resource in completion.resources" :key="resource.id" class="completion-goal" :class="{done: available(resource) >= resource.quantity}">
                            <span class="completion-item"><span class="item item-sm" :class="resource | item('resource')"></span></span>
                            <span class="completion-info">
                                <span class="completion-line">
                                    <strong>@{{ resource.name }}</strong>
                                    <span class="completion-amount">
                                        @{{ available(resource) | number }} / @{{ resource.quantity | number }}
                                        <i v-if="available(resource) >= resource.quantity" class="fas fa-check"></i>
                                    </span>
                                </span>
                                <span class="progress">
                                    <span class="progress-bar" :style="{width: `${Math.min(100, (available(resource) / resource.quantity) * 100)}%`}"></span>
                                </span>
                            </span>
                        </li>
                    </ul>
                    <button class="btn btn-success btn-block"
                            :disabled="!isCompletable(completion)"
                            @click="store(completion)">
                        {{ __('messages.complete') }}
                    </button>
                </div>
            </div>
        </completion>
    </div>
</cargo>
