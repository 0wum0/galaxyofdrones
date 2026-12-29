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
                <div class="row compact-row">
                    <div class="col-lg-6 text-center text-lg-left">
                        <span v-for="resource in completion.resources"
                              class="item item-sm"
                              :class="resource | item('resource')"
                              v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: `${available(resource)} / ${resource.quantity}`}">
                            @{{ resource.quantity | number }}
                        </span>
                        <ul class="completion-goals">
                            <li v-for="resource in completion.resources"
                                :class="available(resource) >= resource.quantity ? 'highlight-success' : 'highlight-warning'">
                                <i class="fas" :class="available(resource) >= resource.quantity ? 'fa-check' : 'fa-angle-right'"></i>
                                @{{ resource.name }}: @{{ available(resource) | number }} / @{{ resource.quantity | number }}
                            </li>
                        </ul>
                    </div>
                    <div class="col-lg-3 pt-lg-2 text-center">
                        <h5>
                            <i class="far fa-clock"></i>
                        </h5>
                        <h5>
                            @{{ remaining | timer }}
                        </h5>
                    </div>
                    <div class="col-lg-3 text-center">
                        <ul class="list-inline">
                            <li class="list-inline-item" v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.experience') }}'}">
                                <i class="fas fa-flask"></i>
                                @{{ completion.experience | number | sign(completion.experience) }}
                            </li>
                            <li class="list-inline-item highlight-warning"
                                v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.energy') }}'}">
                                <i class="fas fa-bolt"></i>
                                @{{ completion.energy | number| sign(completion.energy) }}
                            </li>
                        </ul>
                        <button class="btn btn-success btn-block"
                                :disabled="!isCompletable(completion)"
                                @click="store(completion)">
                            {{ __('messages.complete') }}
                        </button>
                    </div>
                </div>
            </div>
        </completion>
    </div>
</cargo>
