@php
    use App\Game\CommanderManager;

    $icons = CommanderManager::ICONS;
@endphp
<commander-picker v-model="{{ $model }}" inline-template>
    <div v-if="state" class="modal-body separator commander-picker">
        <h6>{{ __('messages.commander.choose') }}</h6>
        <button v-if="!commanders.length" type="button" class="btn btn-sm btn-outline-primary" @click="find()">
            <i class="fas fa-user-astronaut"></i> {{ __('messages.commander.find') }}
        </button>
        <div v-else class="commander-choice" role="group" aria-label="{{ __('messages.commander.choose') }}">
            <button type="button" :class="{active: !value}" :aria-pressed="`${!value}`" @click="$emit('input', undefined)">
                <i class="fas fa-user-slash"></i>
                <span><strong>{{ __('messages.commander.nobody') }}</strong></span>
            </button>
            <button v-for="item in commanders" :key="item.id" type="button" :class="{active: value === item.id}" :disabled="!isFree(item)" :aria-pressed="`${value === item.id}`" @click="choose(item)">
                <img :src="item.image" alt="">
                <span>
                    <strong>@{{ item.name }}</strong>
                    <small v-if="item.rest">{{ __('messages.commander.resting') }}</small>
                    <small v-else-if="item.fleet">{{ __('messages.commander.flying') }} @{{ item.fleet.to }}</small>
                    <small v-else>
                        <template v-for="ability in item.abilities" v-if="ability.is_active">
                            @foreach ($icons as $ability => $icon)
                                <span v-if="ability.type === '{{ $ability }}'" title="{{ __("messages.commander.abilities.{$ability}") }}"><i class="fas {{ $icon }}"></i> +@{{ ability.value.toLocaleString() }}&nbsp;%</span>
                            @endforeach
                        </template>
                    </small>
                </span>
            </button>
        </div>
    </div>
</commander-picker>
