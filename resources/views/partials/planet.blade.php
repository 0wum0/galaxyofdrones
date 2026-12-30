<planet url="{{ route('api_planet_show', '__planet__') }}" inline-template>
    <div class="planet modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        @{{ properties.name }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row info-row info-row-plain">
                        <div class="col-lg-6 text-center">
                            <postcard v-if="data.decor" class="mb-3" :resource="data.resource_id" :decor="data.decor"></postcard>
                            <span v-else class="item" :class="data.resource_id | item('planet')"></span>
                            <p v-if="data.focus" class="mb-2"><span class="focus-badge" :class="`is-${data.focus.type}`"><i class="fas" :class="data.focus.icon"></i> @{{ data.focus.name }}</span></p>
                            @if (App\Game\FocusManager::isEnabled() || App\Game\DecorManager::isEnabled())
                                <button v-if="isFriendly" type="button" class="btn btn-sm btn-primary mb-3" @click="openStyle()"><i class="fas fa-flag"></i> {{ __('messages.decor.title') }}</button>
                            @endif
                            @if (App\Game\VisitManager::isEnabled())
                                <button v-if="data.user_id && !isFriendly" type="button" class="btn btn-sm btn-primary mb-3" @click="visit()"><i class="fas fa-eye"></i> {{ __('messages.visit.open') }}</button>
                            @endif
                            @if (App\Game\ChatManager::isEnabled())
                                <div class="mb-3">
                                    <button type="button" class="btn btn-sm btn-secondary" @click="share()">
                                        <i class="fas fa-satellite-dish"></i> {{ __('messages.chat.link.share') }}
                                    </button>
                                </div>
                            @endif
                        </div>
                        <div class="col-lg-6">
                            <div class="attribute-row separator">
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.coordinate.x') }}
                                        </h6>
                                        <h5>
                                            @{{ geometry.coordinates[0] }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.coordinate.y') }}
                                        </h6>
                                        <h5>
                                            @{{ geometry.coordinates[1] }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.planet.fields') }}
                                        </h6>
                                        <h5>
                                            @{{ data.resource_count }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.planet.slots') }}
                                        </h6>
                                        <h5>
                                            @{{ data.slot_count }}
                                        </h5>
                                    </div>
                                </div>
                                <div v-if="!isCurrent" class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.planet.travel_time') }}
                                        </h6>
                                        <h5>
                                            @{{ data.travel_time | timer }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('messages.owner') }}
                                        </h6>
                                        <h5 v-if="data.user_id">
                                            <a href="#" @click.prevent="openUser()">
                                                <template v-if="data.alliance">[@{{ data.alliance }}]</template>
                                                @{{ data.username }}
                                            </a>
                                        </h5>
                                        <h5 v-else>
                                            @{{ data.username }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                            <div v-if="data.resource" class="planet-resource">
                                <span class="item item-sm" :class="data.resource_id | item('resource')"></span>
                                <div>
                                    <small>{{ __('messages.resource.singular') }}</small>
                                    <strong>@{{ data.resource.name }}</strong>
                                    <small>{{ __('messages.planet.value') }}: @{{ data.resource.efficiency }} <i class="fas fa-bolt"></i></small>
                                </div>
                                <span v-if="data.resource.is_researched" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.planet.researched') }}</span>
                                <span v-else class="highlight-warning"><i class="fas fa-lock"></i> {{ __('messages.planet.not_researched') }}</span>
                            </div>
                            @if (App\Support\Universe::isSeason())
                                <div v-if="data.is_artifact" class="fairness-notice">
                                    <img class="art" src="{{ App\Game\NewsManager::image('season-artifact') }}" alt="">
                                    <p class="highlight-warning">{{ __('messages.season.artifact_planet') }}</p>
                                </div>
                            @endif
                            <div v-if="data.is_infested" class="fairness-notice">
                                <img class="art" src="{{ App\Game\NewsManager::image('swarm-nest') }}" alt="">
                                <p class="highlight-warning">{{ __('messages.invasion.infested', ['value' => config('game.invasion.mining_penalty')]) }}</p>
                            </div>
                            <button v-if="data.moon" type="button" class="discovery-item planet-moon" @click="openMoon()">
                                <img class="art" :src="data.moon.image" alt="">
                                <span>
                                    <strong>{{ __('messages.moon.has_moon') }}</strong>
                                    <small v-if="data.moon.username">{{ __('messages.moon.owner') }}: @{{ data.moon.username }}</small>
                                    <small v-else class="highlight-success">{{ __('messages.moon.free_now') }}</small>
                                </span>
                                <span class="btn btn-sm btn-primary">{{ __('messages.moon.open') }}</span>
                            </button>
                            <div v-if="data.has_world" class="planet-traits">
                                @foreach (App\Game\DiscoveryManager::WORLDS as $id => $effects)
                                    <p v-if="data.resource_id === {{ $id }}">
                                        <i class="fas fa-globe-europe"></i>
                                        <strong>{{ __("messages.discovery.worlds.{$id}.name") }}</strong>
                                        {{ __("messages.discovery.worlds.{$id}.effect", ['value' => config('game.discovery.world_bonus')]) }}
                                    </p>
                                @endforeach
                                @foreach (['nebula' => 'nebula_penalty', 'asteroids' => 'sector_bonus', 'pulsar' => 'sector_bonus'] as $type => $setting)
                                    <div v-if="data.sector === '{{ $type }}'" class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image("discovery-{$type}") }}" alt="">
                                        <p><strong>{{ __("messages.discovery.sectors.{$type}.name") }}</strong><br>{{ __("messages.discovery.sectors.{$type}.effect", ['value' => config("game.discovery.{$setting}")]) }}</p>
                                    </div>
                                @endforeach
                                <div v-if="data.has_passage && !isCurrent" class="fairness-notice">
                                    <img class="art" src="{{ App\Game\NewsManager::image('discovery-wormhole') }}" alt="">
                                    <p class="highlight-success">{{ __('messages.discovery.passage') }}</p>
                                </div>
                            </div>
                            <div v-if="isCurrent" class="attribute-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <router-link :to="{name: 'home'}" class="btn btn-primary btn-block">
                                            {{ __('messages.planet.jump') }}
                                        </router-link>
                                    </div>
                                </div>
                            </div>
                            <div v-else-if="isFriendly" class="attribute-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-primary btn-block"
                                                type="button"
                                                @click="changePlanet()">
                                            {{ __('messages.planet.change') }}
                                        </button>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-success btn-block"
                                                type="button"
                                                @click="openMove({{ App\Models\Movement::TYPE_SUPPORT }})">
                                            {{ __('messages.movement.support') }}
                                        </button>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-success btn-block"
                                                type="button"
                                                @click="openMove({{ App\Models\Movement::TYPE_TRANSPORT }})">
                                            {{ __('messages.movement.transport') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-else-if="data.is_ally" class="attribute-row">
                                <template v-if="data.can_help">
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <button class="btn btn-success btn-block"
                                                    type="button"
                                                    @click="openMove({{ App\Models\Movement::TYPE_SUPPORT }})">
                                                {{ __('messages.movement.support') }}
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <button class="btn btn-success btn-block"
                                                    type="button"
                                                    @click="openMove({{ App\Models\Movement::TYPE_TRANSPORT }})">
                                                {{ __('messages.movement.transport') }}
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <div v-else-if="data.enemy">
                                <div class="mb-3">
                                    <strong>
                                        <template v-if="data.enemy.alliance">[@{{ data.enemy.alliance }}]</template>
                                        @{{ data.enemy.name }}
                                    </strong>
                                    <small>{{ __('validation.attributes.level') }} @{{ data.enemy.level }}</small>
                                    @include('partials.enemy-health', ['enemy' => 'data.enemy'])
                                </div>
                                <p v-if="data.enemy.is_titan">{{ __('messages.titan.help') }}</p>
                                <p v-else>
                                    {{ __('messages.enemy.reward') }}:
                                    @include('partials.reward', ['reward' => 'data.enemy.reward'])
                                </p>
                                <button v-if="data.enemy.can_attack"
                                        class="btn btn-danger btn-block"
                                        type="button"
                                        @click="openMove({{ App\Models\Movement::TYPE_ATTACK }})">
                                    {{ __('messages.movement.attack') }}
                                </button>
                                <p v-else class="highlight-warning mb-0">
                                    <template v-if="data.enemy.is_campaign">{{ __('messages.campaign.other') }}</template>
                                    <template v-else>{{ __('messages.enemy.other_alliance') }}</template>
                                </p>
                            </div>
                            <div v-else class="attribute-row">
                                <div v-if="data.is_war" class="col-lg-12">
                                    <div class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('news-war') }}" alt="">
                                        <p>{{ __('messages.war.planet') }}</p>
                                    </div>
                                </div>
                                <div v-if="data.block_reason || data.ends_protection || data.bounty" class="col-lg-12">
                                    <div v-if="data.block_reason" class="fairness-notice">
                                        <template v-if="data.block_reason === 'truce'">
                                            <img class="art" src="{{ App\Game\NewsManager::image('law-truce') }}" alt="">
                                            <p>{{ __('messages.fairness.blocked_truce') }}</p>
                                        </template>
                                        <template v-else-if="data.block_reason === 'vacation'">
                                            <img class="art" src="{{ App\Game\NewsManager::image('vacation') }}" alt="">
                                            <p>{{ __('messages.fairness.blocked_vacation') }}</p>
                                        </template>
                                        <template v-else-if="data.block_reason === 'newcomer'">
                                            <img class="art" src="{{ App\Game\NewsManager::image('fairness-protection') }}" alt="">
                                            <p>{{ __('messages.fairness.blocked_newcomer') }}</p>
                                        </template>
                                        <template v-else>
                                            <img class="art" src="{{ App\Game\NewsManager::image('fairness-weaker') }}" alt="">
                                            <p>{{ __('messages.fairness.blocked_weaker') }}</p>
                                        </template>
                                    </div>
                                    <div v-else-if="data.ends_protection" class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('fairness-ended') }}" alt="">
                                        <p class="highlight-warning">{{ __('messages.fairness.ends_protection') }}</p>
                                    </div>
                                    <div v-if="data.bounty" class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('fairness-bounty') }}" alt="">
                                        <p class="highlight-warning">{{ __('messages.fairness.bounty') }}: @{{ data.bounty | number }} {{ __('validation.attributes.energy') }}</p>
                                    </div>
                                </div>
                                <div v-if="data.has_shield" class="col-lg-12">
                                    <div class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('occupy-shield') }}" alt="">
                                        <p class="highlight-warning">{{ __('messages.planet.obstacle.shield') }}</p>
                                    </div>
                                </div>
                                <div v-else-if="data.occupy_obstacle === 'resource'" class="col-lg-12">
                                    <div class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('occupy-research') }}" alt="">
                                        <div>
                                            <p class="highlight-warning mb-1">
                                                <strong>{{ __('messages.planet.obstacle.title') }}</strong><br>
                                                <span v-text="`{{ __('messages.planet.obstacle.resource', ['resource' => '${data.resource.name}']) }}`"></span>
                                                <span v-if="data.resource.before" v-text="`{{ __('messages.planet.obstacle.before', ['resources' => '${data.resource.before}']) }}`"></span>
                                            </p>
                                            <button type="button" class="btn btn-sm btn-primary" @click="openLaboratory()">
                                                <i class="fas fa-flask"></i> {{ __('messages.planet.obstacle.research') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div v-else-if="data.occupy_obstacle === 'capital'" class="col-lg-12">
                                    <div class="fairness-notice">
                                        <img class="art" src="{{ App\Game\NewsManager::image('occupy-shield') }}" alt="">
                                        <p class="highlight-warning">{{ __('messages.planet.obstacle.capital') }}</p>
                                    </div>
                                </div>
                                <div v-else-if="!data.block_reason && data.settler && data.settler.quantity < data.settler.needed" class="col-lg-12">
                                    <p>
                                        <i class="fas fa-info-circle"></i>
                                        <span v-text="`{{ __('messages.planet.obstacle.settler', ['needed' => '${data.settler.needed}', 'settler' => '${data.settler.name}', 'quantity' => '${data.settler.quantity}']) }}`"></span>
                                        <template v-if="!data.settler.is_researched">{{ __('messages.planet.obstacle.settler_research') }}</template>
                                    </p>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-primary btn-block"
                                                type="button"
                                                data-guide-scout
                                                @click="openMove({{ App\Models\Movement::TYPE_SCOUT }})"
                                                :disabled="data.has_shield || Boolean(data.block_reason)">
                                            {{ __('messages.movement.scout') }}
                                        </button>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-danger btn-block"
                                                type="button"
                                                @click="openMove({{ App\Models\Movement::TYPE_ATTACK }})"
                                                :disabled="data.has_shield || Boolean(data.block_reason)">
                                            {{ __('messages.movement.attack') }}
                                        </button>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <button class="btn btn-success btn-block"
                                                type="button"
                                                @click="openMove({{ App\Models\Movement::TYPE_OCCUPY }})"
                                                :disabled="data.has_shield || Boolean(data.block_reason) || !data.can_occupy">
                                            {{ __('messages.movement.occupy') }}
                                        </button>
                                    </div>
                                </div>
                                <div v-if="data.user_id && !data.block_reason" class="col-lg-12">
                                    <button class="btn btn-sm btn-block btn-primary" type="button" @click="openContract()">
                                        <i class="fas fa-handshake"></i>
                                        {{ __('messages.contract.hire_scout') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</planet>
