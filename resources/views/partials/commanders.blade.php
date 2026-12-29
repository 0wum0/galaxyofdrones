@php
    use App\Game\CommanderManager;
    use App\Game\NewsManager;

    $icons = CommanderManager::ICONS;
@endphp
<commanders url="{{ route('api_commander') }}"
            :translations='@json(['failed' => __('messages.commander.failed')], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="commanders modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.commander.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-commander') }}'); background-position: center 30%">
                    <p>{{ __('messages.commander.banner') }}</p>
                </div>
                <div v-if="isFailed && !state" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.commander.failed') }}</p></div>
                <template v-if="state && selected">
                    <div class="modal-body commander-traces">
                        <strong><i class="fas fa-shoe-prints"></i> @{{ state.traces | number(0) }} {{ __('messages.commander.traces') }}</strong>
                        <small v-if="!state.is_first">{{ __('messages.commander.traces_help') }}</small>
                        <span v-else class="highlight-success">{{ __('messages.commander.first') }}</span>
                    </div>
                    <div class="modal-body separator commander-detail" :class="`is-${selected.rarity}`">
                        <button type="button" class="commander-portrait" title="{{ __('messages.commander.listen') }}" @click="speak(selected)">
                            <img :key="selected.type" :src="selected.image" :alt="selected.name" :class="{'is-unknown': !selected.id}">
                            <i class="fas fa-volume-up"></i>
                        </button>
                        <div>
                            <h4>@{{ selected.name }}</h4>
                            <p class="commander-title">
                                @{{ selected.title }} ·
                                @foreach (array_keys(CommanderManager::RARITIES) as $rarity)
                                    <span v-if="selected.rarity === '{{ $rarity }}'" class="commander-rarity">{{ __("messages.commander.rarities.{$rarity}") }}</span>
                                @endforeach
                            </p>
                            <p>@{{ selected.text }}</p>
                            <div class="commander-abilities">
                                <span v-for="ability in selected.abilities" :key="ability.type" :class="{'is-locked': !ability.is_active}">
                                    @foreach ($icons as $ability => $icon)
                                        <template v-if="ability.type === '{{ $ability }}'">
                                            <i class="fas {{ $icon }}"></i>
                                            <strong>{{ $ability === CommanderManager::RESCUE ? '−' : '+' }}@{{ ability.value.toLocaleString() }}&nbsp;%</strong>
                                            {{ $ability === CommanderManager::RESCUE ? __('messages.commander.losses') : __("messages.commander.abilities.{$ability}") }}
                                        </template>
                                    @endforeach
                                    <small v-if="!ability.is_active"><i class="fas fa-lock"></i> {{ __('messages.commander.from_level', ['level' => CommanderManager::SECOND_LEVEL]) }}</small>
                                </span>
                            </div>
                            <template v-if="selected.id">
                                <div class="commander-level">
                                    <strong>{{ __('messages.commander.level') }} @{{ selected.level }}</strong>
                                    <span class="rank-bar"><i :style="{width: `${selected.progress}%`}"></i></span>
                                    <small v-if="selected.next">@{{ selected.next | number(0) }} {{ __('messages.commander.next') }}</small>
                                    <small v-else class="highlight-success">{{ __('messages.commander.max') }}</small>
                                </div>
                                <p class="commander-state">
                                    <span v-if="selected.rest" class="highlight-warning"><i class="fas fa-bed"></i> {{ __('messages.commander.resting') }}: @{{ selected.rest | timer }}</span>
                                    <button v-else-if="selected.fleet" type="button" class="btn btn-sm btn-outline-primary" @click="showFleet(selected)">
                                        <i class="fas fa-space-shuttle"></i>
                                        <template v-if="selected.fleet.remaining">{{ __('messages.commander.flying') }}</template><template v-else>{{ __('messages.commander.guarding') }}</template>
                                        @{{ selected.fleet.to }}
                                    </button>
                                    <span v-else class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.commander.ready') }}</span>
                                </p>
                                <template v-if="selected.next">
                                    <button type="button" class="btn btn-primary" :disabled="isSubmitted || !state.traces" @click="train(selected)">
                                        <i class="fas fa-dumbbell"></i> {{ __('messages.commander.train') }}
                                    </button>
                                    <small class="commander-hint">{{ __('messages.commander.train_help', ['count' => CommanderManager::TRAINING]) }}</small>
                                </template>
                            </template>
                            <button v-else type="button" class="btn btn-success" :disabled="isSubmitted || state.traces < selected.cost" @click="recruit(selected)">
                                <i class="fas fa-user-plus"></i>
                                <template v-if="selected.cost">{{ __('messages.commander.recruit') }}: @{{ Math.min(state.traces, selected.cost) }} / @{{ selected.cost }} <i class="fas fa-shoe-prints"></i></template>
                                <template v-else>{{ __('messages.commander.free') }}</template>
                            </button>
                            <p v-if="error" class="highlight-danger mt-2 mb-0" role="alert">@{{ error }}</p>
                        </div>
                    </div>
                    <div class="modal-body separator commander-list">
                        <button v-for="item in commanders" :key="item.type" type="button" :class="[`is-${item.rarity}`, {active: item.type === selected.type, 'is-unknown': !item.id}]" :aria-pressed="`${item.type === selected.type}`" @click="select(item)">
                            <img :src="item.image" alt="" loading="lazy">
                            <strong>@{{ item.name }}</strong>
                            <small v-if="item.id">{{ __('messages.commander.level') }} @{{ item.level }}</small>
                            <small v-else-if="item.cost"><i class="fas fa-shoe-prints"></i> @{{ Math.min(state.traces, item.cost) }} / @{{ item.cost }}</small>
                            <small v-else class="highlight-success"><i class="fas fa-gift"></i></small>
                            <i v-if="item.id && !isFree(item)" class="fas commander-busy" :class="item.rest ? 'fa-bed' : 'fa-space-shuttle'"></i>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</commanders>
