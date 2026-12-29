<div v-if="origins.length" class="modal-body separator move-origins">
    <h6>{{ __('messages.fleet.choose_origin') }}</h6>
    <p v-if="!choosableOrigins.some(item => shipCount(item) > 0)" class="highlight-warning mb-0">{{ __('messages.fleet.no_origin') }}</p>
    <div v-else class="fleet-planets" role="group" aria-label="{{ __('messages.fleet.choose_origin') }}">
        <button v-for="item in choosableOrigins" :key="item.id" type="button" class="fleet-planet" :class="{active: item.id === planet.id, late: !isReady(item)}"
                :aria-pressed="`${item.id === planet.id}`" @click="selectOrigin(item)">
            <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
            <span>
                <strong>@{{ item.display_name }}</strong>
                <small><i class="fas fa-space-shuttle"></i> @{{ shipCount(item) | number(0) }}</small>
                <small v-if="shipCount(item)"><i class="far fa-clock"></i> @{{ shortestTime(item) | timer }}</small>
            </span>
        </button>
    </div>
</div>
<div v-if="error" class="modal-body separator"><p class="highlight-danger mb-0" role="alert">@{{ error }}</p></div>
