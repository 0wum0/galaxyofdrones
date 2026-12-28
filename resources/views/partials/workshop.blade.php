@php
    use App\Game\NewsManager;

    $stats = ['attack' => 'fa-crosshairs', 'defense' => 'fa-shield-alt', 'speed' => 'fa-rocket', 'capacity' => 'fa-boxes', 'detection' => 'fa-satellite-dish', 'time' => 'fa-clock'];
    $specials = ['stealth' => 'fa-user-secret', 'breaker' => 'fa-bomb', 'drill' => 'fa-gem'];
@endphp
<workshop :is-enabled="isEnabled && isSelectedTab('workshop')"
          url="{{ route('api_design') }}"
          store-url="{{ str_replace('/0', '/__unit__', route('api_design_update', 0)) }}"
          :translations='@json(Illuminate\Support\Arr::only(__('messages.design'), ['saved', 'failed']), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div v-if="isEnabled && data" class="workshop">
        <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-workshop') }}')">
            <p>{{ __('messages.design.banner') }}</p>
        </div>
        <div class="modal-body">
            <p v-if="!data.is_enabled" class="highlight-warning">{{ __('messages.design.error.disabled') }}</p>
            <p class="mb-0">{{ __('messages.design.help') }}</p>
        </div>
        <div v-if="!data.units.length" class="modal-body separator">
            <p class="mb-0">{{ __('messages.design.empty') }}</p>
        </div>
        <template v-if="unit">
            <div class="modal-body separator workshop-units">
                <button v-for="item in data.units" :key="item.id" type="button" class="workshop-unit" :class="{active: item.id === unitId}" :aria-pressed="item.id === unitId ? 'true' : 'false'" @click="select(item)">
                    <span class="item item-sm" :class="item | item('unit')"></span>
                    <small>@{{ item.name }}</small>
                    <span class="workshop-dots">
                        <i v-for="(type, index) in item.modules" :key="index" class="fa-circle" :class="type ? 'fas highlight-success' : 'far'"></i>
                    </span>
                </button>
            </div>
            <div class="modal-body separator">
                <h5>@{{ unit.name }}</h5>
                <div class="workshop-slots">
                    <button v-for="(place, index) in data.slots" :key="index" type="button" class="workshop-slot" :class="{active: slot === index, locked: !place.is_open}" :disabled="!place.is_open || !data.is_enabled" @click="openSlot(index)">
                        <template v-if="modules[index]">
                            <img class="art" :class="{'art-muted': !place.is_open}" :src="module(modules[index]).image" alt="">
                            <strong>@{{ module(modules[index]).name }}</strong>
                        </template>
                        <template v-else>
                            <span class="workshop-empty"><i class="fas" :class="place.is_open ? 'fa-plus' : 'fa-lock'"></i></span>
                            <strong v-if="place.is_open">{{ __('messages.design.free') }}</strong>
                        </template>
                        <small v-if="!place.is_open">{{ __('messages.design.level') }} @{{ place.level }}</small>
                    </button>
                </div>
                <div v-if="slot !== undefined" class="workshop-modules">
                    <button v-for="item in available()" :key="item.type" type="button" class="discovery-item" :disabled="item.is_locked" @click="choose(item.type)">
                        <img class="art" :class="{'art-muted': item.is_locked}" :src="item.image" alt="" loading="lazy">
                        <span>
                            <strong><i class="fas" :class="item.icon"></i> @{{ item.name }}</strong>
                            <small>@{{ item.description }}</small>
                            <small v-if="item.is_locked" class="highlight-warning"><i class="fas fa-lock"></i> {{ __('messages.design.locked') }}</small>
                            <small>
                                @foreach ($stats + $specials as $name => $icon)
                                    <span v-if="item.values.{{ $name }}" class="workshop-value" :class="isGood('{{ $name }}', item.values.{{ $name }}) ? 'highlight-success' : 'highlight-danger'">
                                        {{ __("messages.design.stats.{$name}") }} <span v-text="signed(item.values.{{ $name }})"></span>
                                    </span>
                                @endforeach
                            </small>
                        </span>
                    </button>
                    <button v-if="modules[slot]" type="button" class="btn btn-danger" @click="choose(null)">
                        <i class="fas fa-times"></i> {{ __('messages.design.remove') }}
                    </button>
                </div>
            </div>
            <div class="modal-body separator">
                <h5>{{ __('messages.design.values') }}</h5>
                <ul class="workshop-stats">
                    <li v-for="stat in stats" :key="stat.name">
                        @foreach ($stats as $name => $icon)
                            <span v-if="stat.name === '{{ $name }}'"><i class="fas fa-fw {{ $icon }}"></i> {{ __("messages.design.stats.{$name}") }}</span>
                        @endforeach
                        <strong>
                            <template v-if="stat.name === 'time'">@{{ Math.round(stat.value) | timer }}</template>
                            <template v-else>@{{ stat.value }}</template>
                            <small v-if="stat.change" :class="stat.isGood ? 'highlight-success' : 'highlight-danger'">(@{{ signed(stat.change) }})</small>
                        </strong>
                    </li>
                </ul>
                <p v-if="remaining" class="highlight-warning"><i class="far fa-clock"></i> {{ __('messages.design.cooldown') }}: @{{ remaining | timer }}</p>
                <p v-if="notice" class="highlight-success" role="status">@{{ notice }}</p>
                <p v-if="error" class="highlight-danger" role="alert">@{{ error }}</p>
                <template v-if="isChanged">
                    <button type="button" class="btn btn-success" :disabled="!canSave" @click="save()">
                        {{ __('messages.design.save') }} <template v-if="cost">(<i class="fas fa-bolt"></i> @{{ cost | number }})</template>
                    </button>
                    <button type="button" class="btn btn-primary" @click="reset()">{{ __('messages.design.reset') }}</button>
                </template>
            </div>
        </template>
    </div>
</workshop>
