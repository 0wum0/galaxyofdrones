@php use App\Game\NewsManager; @endphp
<template v-if="alliance && isSelectedTab('defense') && defense">
    <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-defense') }}')">
        <p>{{ __('messages.station.banner') }}</p>
    </div>
    <div v-if="success" class="modal-body">
        <p class="highlight-success mb-0" role="status">@{{ success }}</p>
    </div>
    <template v-if="station">
        <div class="modal-body separator">
            <button type="button" class="btn btn-sm btn-primary mb-3" @click="station = null"><i class="fas fa-arrow-left"></i> {{ __('messages.station.back') }}</button>
            <h5>{{ __('messages.station.target') }} @{{ station.name }} (@{{ station.username }})</h5>
            <p v-if="!station.planets.length" class="highlight-warning mb-0">{{ __('messages.fleet.no_fleet') }}</p>
            <template v-else>
                <p>{{ __('messages.station.from') }}</p>
                <div class="fleet-planets">
                    <button v-for="item in station.planets" :key="item.id" type="button" class="fleet-planet" :class="{active: item.id === station.planetId}"
                            :aria-pressed="item.id === station.planetId" @click="selectHangar(item.id)">
                        <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
                        <span><strong>@{{ item.name }}</strong><small>{{ __('messages.discovery.from') }} @{{ fastest(item) | timer }}</small></span>
                    </button>
                </div>
                <form class="fleet-form" @submit.prevent="sendStation()">
                    <div v-for="unit in hangar.units" :key="unit.id" class="fleet-unit">
                        <span class="item item-sm" :class="unit | item('unit')"></span>
                        <label :for="`station-unit-${unit.id}`">@{{ unit.name }}
                            <small><i class="fas fa-shield-alt"></i> @{{ unit.defense | number(0) }} · <i class="far fa-clock"></i> @{{ unit.seconds | timer }}</small>
                        </label>
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <button type="button" class="btn btn-primary" title="{{ __('messages.fleet.all') }}" @click="$set(station.quantity, unit.id, unit.quantity)"><i class="fas fa-clipboard-check"></i></button>
                            </div>
                            <input :id="`station-unit-${unit.id}`" v-model.number="station.quantity[unit.id]" class="form-control" type="number" min="0" :max="unit.quantity" :placeholder="unit.quantity">
                        </div>
                    </div>
                    @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'station.commanderId'])
                    <button class="btn btn-block btn-success" :disabled="isSubmitted || !canStation">
                        {{ __('messages.station.station') }} <template v-if="stationSeconds"><i class="far fa-clock"></i> @{{ stationSeconds | timer }}</template>
                    </button>
                </form>
            </template>
        </div>
    </template>
    <template v-else>
        <div class="modal-body">
            <p class="mb-0">{{ __('messages.station.help') }}</p>
        </div>
        <div class="modal-body separator">
            <h5><i class="fas fa-exclamation-triangle"></i> {{ __('messages.station.threats') }}</h5>
            <p v-if="!defense.threats.length" class="highlight-success mb-0">{{ __('messages.station.no_threats') }}</p>
            <div v-for="item in defense.threats" :key="item.id" class="alliance-row is-threat">
                <img class="art" src="{{ NewsManager::image('news-battle') }}" alt="">
                <div class="alliance-text">
                    <strong><template v-if="item.attacker_alliance">[@{{ item.attacker_alliance }}] </template>@{{ item.attacker }}</strong>
                    <span><template v-if="item.is_occupy">{{ __('messages.station.occupies') }}</template><template v-else>{{ __('messages.station.attacks') }}</template>: @{{ item.planet }} (@{{ item.username }})</span>
                    <small class="highlight-danger"><i class="far fa-clock"></i> {{ __('messages.station.arrives') }} @{{ item.remaining | timer }}</small>
                </div>
                <button v-if="item.is_own" type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="callHelp(item)"><i class="fas fa-bullhorn"></i> {{ __('messages.station.call') }}</button>
                <button v-else-if="defense.is_enabled" type="button" class="btn btn-sm btn-success" @click="startStation({id: item.planet_id, name: item.planet}, item.username)"><i class="fas fa-shield-alt"></i> {{ __('messages.station.defend') }}</button>
            </div>
        </div>
        <div class="modal-body separator">
            <h5><i class="fas fa-rocket"></i> {{ __('messages.station.own') }}</h5>
            <p v-if="!defense.own_fleets.length" class="mb-0">{{ __('messages.station.no_own') }}</p>
            <div v-for="fleet in defense.own_fleets" :key="fleet.id" class="alliance-row">
                <div class="alliance-text">
                    <strong>@{{ fleet.planet }}</strong>
                    <small><span v-for="(unit, index) in fleet.units" :key="unit.id"><template v-if="index">, </template>@{{ unit.quantity | number(0) }} @{{ unit.name }}</span></small>
                    <small v-if="!fleet.is_joined"><i class="far fa-clock"></i> {{ __('messages.station.arrives') }} @{{ fleet.remaining | timer }}</small>
                </div>
                <button v-if="fleet.is_joined" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="recall(fleet)">{{ __('messages.station.recall') }}</button>
            </div>
        </div>
        <div v-for="member in defense.members" :key="member.username" class="modal-body separator tile">
            <div class="alliance-row">
                <img class="art" :src="member.avatar" alt="">
                <div class="alliance-text"><strong>@{{ member.username }}</strong><small v-if="member.is_own">{{ __('messages.station.own_planets') }}</small></div>
            </div>
            <div v-for="planet in member.planets" :key="planet.id" class="alliance-planet" :class="{'is-threat': planet.threats}">
                <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                <div class="alliance-text">
                    <strong>@{{ planet.name }} <i v-if="planet.is_capital" class="fas fa-star" title="{{ __('messages.planet.capital') }}"></i></strong>
                    <small v-if="planet.is_shielded" class="highlight-success"><i class="fas fa-shield-alt"></i> {{ __('messages.station.shielded') }}</small>
                    <small v-if="!planet.fleets.length">{{ __('messages.station.no_fleets') }}</small>
                    <small v-for="fleet in planet.fleets" :key="fleet.id" :class="{'highlight-success': fleet.is_own}">
                        @{{ fleet.username }}: <span v-for="(unit, index) in fleet.units" :key="unit.id"><template v-if="index">, </template>@{{ unit.quantity | number(0) }} @{{ unit.name }}</span>
                        <template v-if="!fleet.is_joined">(<i class="far fa-clock"></i> @{{ fleet.remaining | timer }})</template>
                        <a v-else-if="member.is_own && !fleet.is_own" href="#" @click.prevent="recall(fleet)">{{ __('messages.station.send_home') }}</a>
                    </small>
                </div>
                <div v-if="!member.is_own" class="alliance-actions">
                    <button v-if="defense.is_enabled" type="button" class="btn btn-sm btn-success" @click="startStation(planet, member.username)">{{ __('messages.station.station') }}</button>
                    <button v-if="defense.can_shield && !planet.is_shielded" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted || defense.solarion < defense.shield_cost" @click="giveShield(planet)">
                        {{ __('messages.station.shield') }} (@{{ defense.shield_cost }} <i class="fas fa-sun"></i>)
                    </button>
                </div>
            </div>
        </div>
    </template>
</template>
