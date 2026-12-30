<enemy url="{{ route('api_enemy') }}"
       summon-url="{{ route('api_enemy_summon') }}"
       :attack-type="{{ App\Models\Movement::TYPE_ATTACK }}" inline-template>
    <div class="enemy modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.enemy.plural') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <template v-if="isLoaded">
                    <div class="modal-body">
                        <ul class="nav nav-tabs nav-fill">
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('pirates')}" href="#" @click.prevent="selectTab('pirates')">
                                    {{ __('messages.enemy.pirates') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('boss')}" href="#" @click.prevent="selectTab('boss')">
                                    {{ __('messages.enemy.boss') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('swarm')}" href="#" @click.prevent="selectTab('swarm')">
                                    {{ __('messages.invasion.short') }}
                                </a>
                            </li>
                            <li v-if="data.titan" class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('titan')}" href="#" @click.prevent="selectTab('titan')">
                                    {{ __('messages.titan.short') }}
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div v-if="isSelectedTab('pirates') || isSelectedTab('boss')" class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-enemy') }}')">
                        <p>{{ __('messages.banner.enemy') }}</p>
                    </div>
                    @include('partials.enemy-invasion')
                    @include('partials.enemy-titan')
                    <div v-if="isSelectedTab('pirates') || isSelectedTab('boss')" class="modal-body separator">
                        <p v-if="isSelectedTab('pirates')" class="mb-0">{{ __('messages.enemy.pirate_help') }}</p>
                        <p v-else class="mb-0">{{ __('messages.enemy.boss_help') }}</p>
                    </div>

                    <div v-for="item in enemies" :key="item.id" class="modal-body separator tile">
                        <div class="task-item">
                            <img class="art" :src="item.is_titan ? '{{ App\Game\NewsManager::image('titan') }}' : item.is_swarm ? '{{ App\Game\NewsManager::image('swarm-nest') }}' : item.is_boss ? '{{ App\Game\NewsManager::image('achievement-boss') }}' : '{{ App\Game\NewsManager::image('achievement-pirate') }}'" alt="">
                            <div class="task-text">
                                <strong>
                                    <i class="fas" :class="item.is_swarm ? 'fa-bug' : (item.is_boss || item.is_titan ? 'fa-dragon' : 'fa-skull-crossbones')"></i>
                                    @{{ item.name }}
                                </strong>
                                <small>{{ __('validation.attributes.level') }} @{{ item.level }}</small>
                                @include('partials.enemy-health', ['enemy' => 'item'])
                                <div v-if="item.reward">
                                    {{ __('messages.enemy.reward') }}:
                                    @include('partials.reward', ['reward' => 'item.reward'])
                                </div>
                                <small v-if="item.fleet_count" class="highlight-warning">
                                    <i class="fas fa-rocket"></i>
                                    {{ __('messages.enemy.fleets') }}: @{{ item.fleet_count }}
                                </small>
                            </div>
                            <div class="enemy-actions">
                                <button type="button" class="btn btn-sm btn-danger btn-block" @click="attack(item)">
                                    {{ __('messages.movement.attack') }}
                                </button>
                                <button type="button" class="btn btn-sm btn-primary btn-block" @click="show(item)">
                                    {{ __('messages.enemy.show') }}
                                </button>
                            </div>
                        </div>
                        <ol v-if="item.damages.length" class="enemy-damages">
                            <li v-for="damage in item.damages" :class="{'highlight-success': damage.is_own}">
                                @{{ damage.username }}: @{{ damage.damage | number }}
                            </li>
                        </ol>
                    </div>

                    <div v-if="isSelectedTab('pirates') && !data.pirates.length" class="modal-body separator text-center">
                        <template v-if="data.is_pirate_enabled">{{ __('messages.enemy.pirate_empty') }}</template>
                        <template v-else>{{ __('messages.enemy.disabled') }}</template>
                    </div>

                    <div v-if="isSelectedTab('boss') && !data.boss" class="modal-body separator text-center">
                        <template v-if="!data.is_boss_enabled">{{ __('messages.enemy.disabled') }}</template>
                        <template v-else-if="!data.alliance">
                            <p>{{ __('messages.enemy.no_alliance') }}</p>
                            <button type="button" class="btn btn-success" @click="openAlliance()">
                                <i class="fas fa-users"></i>
                                {{ __('messages.alliance.plural') }}
                            </button>
                        </template>
                        <template v-else-if="data.alliance.ready_at">
                            {{ __('messages.enemy.ready') }} @{{ data.alliance.ready_at | fromNow }}
                        </template>
                        <template v-else-if="!data.alliance.can_summon">{{ __('messages.enemy.no_officer') }}</template>
                        <form v-else method="post" @submit.prevent="summon()">
                            <div class="form-group">
                                <label for="enemy-level">{{ __('messages.enemy.choose') }}</label>
                                <select id="enemy-level" class="form-control" v-model.number="level">
                                    <option v-for="item in data.alliance.levels" :value="item.level">
                                        @{{ item.name }} ({{ __('validation.attributes.level') }} @{{ item.level }}, {{ __('messages.enemy.strength') }} @{{ item.health | number }})
                                    </option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-danger" :disabled="isSubmitted">
                                <i class="fas fa-dragon"></i>
                                {{ __('messages.enemy.summon') }}
                            </button>
                        </form>
                    </div>
                    <div v-if="failure" class="modal-body separator">
                        <p class="highlight-danger mb-0" role="alert">
                            <template v-if="failure === true">{{ __('messages.alliance.failed') }}</template>
                            <template v-else>@{{ failure }}</template>
                        </p>
                    </div>
                </template>
            </div>
        </div>
    </div>
</enemy>
