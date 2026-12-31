<upgrade :central-type="{{ App\Models\Building::TYPE_CENTRAL }}"
         url="{{ route('api_upgrade', '__grid__') }}"
         store-url="{{ route('api_upgrade_store', '__grid__') }}"
         star-url="{{ route('api_upgrade_store_star', '__grid__') }}"
         destroy-url="{{ route('api_upgrade_destroy', '__grid__') }}"
         queue-url="{{ str_replace('/0', '/__path__', route('api_queue_upgrade_store', 0)) }}" inline-template>
    <div class="upgrade modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        @{{ building.name }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="modal-body">
                    @include('partials.building')
                    <p v-if="hasNewLook" class="highlight-warning text-center mb-0">
                        <i class="fas fa-star"></i>
                        <span v-if="hasGoldenLook">{{ __('messages.building.golden_look') }}</span>
                        <span v-else>{{ __('messages.building.new_look') }}</span>
                    </p>
                </div>
                @include('partials.masterwork')
                <div v-if="data.queue.length || canQueue" class="modal-body separator queue">
                    @include('partials.queue')
                    <button v-if="canQueue" type="button" class="btn btn-primary btn-block" :disabled="isQueueSubmitted" @click="enqueue()">
                        <i class="fas fa-plus"></i>
                        <span v-text="`{{ __('messages.queue.add_upgrade', ['level' => '${data.queue_next.level}']) }}`"></span>
                        <small class="ml-2"><i class="fas fa-bolt"></i> @{{ data.queue_next.cost | number }}</small>
                        <small class="ml-2"><i class="far fa-clock"></i> @{{ data.queue_next.time | timer }}</small>
                    </button>
                </div>

                @include('partials.producer')
                @include('partials.scout')
                @include('partials.trader')
                @include('partials.trainer')
                @if (App\Game\OfficerManager::isEnabled())
                    @foreach (['energy' => App\Models\Building::TYPE_PRODUCER, 'cargo' => App\Models\Building::TYPE_TRADER] as $officer => $type)
                        <div v-if="data.building.type === {{ $type }}" class="modal-body separator officer-link">
                            <img src="{{ App\Game\NewsManager::image("officer-{$officer}") }}" alt="">
                            <p>{{ __("messages.officer.types.{$officer}.hint") }}</p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openOfficers('{{ $officer }}')">{{ __('messages.officer.open') }}</button>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</upgrade>
