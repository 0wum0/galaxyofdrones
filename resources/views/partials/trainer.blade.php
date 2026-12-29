<trainer :type="{{ App\Models\Building::TYPE_TRAINER }}"
          :building="building"
          :grid="grid"
          url="{{ route('api_trainer', '__grid__') }}"
          store-url="{{ route('api_trainer_store', ['__grid__', '__unit__']) }}"
          destroy-url="{{ route('api_trainer_destroy', '__grid__') }}"
          queue-url="{{ str_replace('/0', '/__path__', route('api_queue_upgrade_store', 0)) }}" inline-template>
    <div v-if="isEnabled" class="trainer">
        <div v-if="remaining" class="modal-body separator queue">
            <div class="queue-running">
                <span class="item item-sm" :class="{id: data.unit_id} | item('unit')"></span>
                <div>
                    <small>{{ __('messages.queue.running') }}</small>
                    <strong>@{{ data.quantity | number }} x @{{ data.unit_name }}</strong>
                    <span>@{{ remaining | timer }}</span>
                </div>
                <button class="btn btn-warning" @click="destroy()">
                    {{ __('messages.cancel') }}
                </button>
                @include('partials.speedup', ['type' => "'training'", 'id' => 'grid.id'])
            </div>
        </div>
        <div v-if="data.queue.length || queueError" class="modal-body separator queue">
            @include('partials.queue')
        </div>
        <div class="modal-body separator">
            <div class="tab-content" v-if="data.units.length">
                <div v-for="unit in data.units" class="tab-pane" :class="{active: isSelected(unit)}">
                    @include('partials.unit')
                </div>
            </div>
        </div>
        <div class="modal-body separator">
            <ul class="nav nav-pills">
                <li class="nav-item" v-for="unit in data.units">
                    <a class="nav-link"
                       :class="{active: isSelected(unit)}"
                       href="#"
                       :data-guide-id="unit.id"
                       @click.prevent="select(unit)">
                        <span class="item item-sm" :class="unit | item('unit')">
                            @{{ unit.name }}
                        </span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</trainer>
