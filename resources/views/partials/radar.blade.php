<radar :is-enabled="isEnabled && isSelectedTab('radar')"
       url="{{ route('api_monitor_show') }}"
       :close="close" inline-template>
    <div v-if="isEnabled" class="radar">
        <div class="modal-body separator">
            <h5>{{ __('messages.movement.attacks') }}</h5>
            <p v-if="!data.incoming_movements.length">{{ __('messages.movement.no_attacks') }}</p>
        </div>
        <movement v-for="movement in data.incoming_movements"
                  :key="movement.id"
                  :movement="movement"
                  :can-move="isRouteName('starmap')"
                  :move="move"
                  :open="open" inline-template>
            <div  class="modal-body separator">
                <div class="row compact-row">
                    <div class="col-lg-2 text-center text-lg-left">
                        <span class="item item-sm" :class="movement.end.resource_id | item('planet')">
                            @{{ movement.end.display_name }}
                        </span>
                    </div>
                    <div class="col-lg-5 pt-lg-2 text-center">
                        <h5 class="highlight-danger">
                            <i class="fas fa-arrow-left"></i>
                        </h5>
                        <h5>
                            @{{ remaining | timer }}
                        </h5>
                    </div>
                    <div class="col-lg-2 text-center">
                        <span class="item item-sm" :class="movement.start.resource_id | item('planet')">
                            @{{ movement.start.display_name }}
                        </span>
                    </div>
                    <div class="col-lg-3 pt-lg-3">
                        <button class="btn btn-danger btn-block" @click="open(movement)">
                            {{ __('messages.fleet.show_attack') }}
                        </button>
                        <button class="btn btn-primary btn-block"
                                :disabled="!canMove"
                                @click="move(movement)">
                            {{ __('messages.move') }}
                        </button>
                    </div>
                </div>
            </div>
        </movement>
        <div class="modal-body separator">
            <h5>{{ __('messages.movement.fleets') }}</h5>
            <p v-if="!data.fleets.length">{{ __('messages.movement.no_fleets') }}</p>
        </div>
        <movement v-for="movement in data.fleets"
                  :key="`fleet-${movement.id}`"
                  :movement="movement"
                  :can-move="isRouteName('starmap')"
                  :move="move"
                  :open="open" inline-template>
            <div class="modal-body separator fleet">
                <div class="row compact-row">
                    <div class="col-lg-9">
                        <h6>
                            @foreach (__('messages.movement.types') as $type => $name)
                                <template v-if="movement.type === {{ $type }}">{{ $name }}</template>
                            @endforeach
                        </h6>
                        <p>
                            @{{ movement.start.display_name }}
                            <i class="fas fa-arrow-right"></i>
                            @{{ movement.end.display_name }}
                            <span class="fleet-time"><i class="far fa-clock"></i> @{{ remaining | timer }}</span>
                        </p>
                        <div>
                            <span v-for="unit in movement.units"
                                  :key="`unit-${unit.id}`"
                                  class="item item-sm"
                                  :class="unit | item('unit')"
                                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.quantity}">
                                @{{ unit.quantity | number }}
                            </span>
                            <span v-for="resource in movement.resources"
                                  :key="`resource-${resource.id}`"
                                  class="item item-sm"
                                  :class="resource | item('resource')"
                                  v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.quantity}">
                                @{{ resource.quantity | number }}
                            </span>
                        </div>
                    </div>
                    <div class="col-lg-3 pt-lg-3">
                        <button class="btn btn-success btn-block" @click="open(movement)">
                            {{ __('messages.fleet.show') }}
                        </button>
                        <button class="btn btn-primary btn-block"
                                :disabled="!canMove"
                                @click="move(movement)">
                            {{ __('messages.move') }}
                        </button>
                    </div>
                </div>
            </div>
        </movement>
    </div>
</radar>
