<battle-log :is-enabled="isEnabled && isSelectedTab('battle-log')"
            :open-after-hidden="openAfterHidden"
            url="{{ route('api_battle_log') }}"
            share-url="{{ str_replace('/0/', '/__battle__/', route('api_battle_log_share', 0)) }}" inline-template>
    <div v-if="isEnabled" class="battle-log">
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.battle_log.empty') }}
            </p>
        </div>
        <template v-else>
            <template v-for="battle_log in data.data">
                <div class="modal-body separator">
                    <div class="row compact-row">
                        <template v-if="battle_log.is_attack">
                            <div class="col-lg-2 text-center text-lg-left">
                                <span class="item item-sm"
                                      :class="battle_log.start.resource_id | item('planet')">
                                    @{{ battle_log.start.name }}
                                </span>
                            </div>
                            <div class="col-lg-4 pt-lg-2 text-center">
                                <h5 class="highlight-warning">
                                    <i class="fas fa-arrow-right"></i>
                                </h5>
                                <h5>
                                    @{{ battle_log.report.title }}
                                </h5>
                                <small>
                                    @{{ battle_log.created_at | fromNow }}
                                </small>
                            </div>
                            <div class="col-lg-2 text-center">
                                <span class="item item-sm"
                                      :class="battle_log.end.resource_id | item('planet')">
                                    @{{ battle_log.end.name }}
                                </span>
                            </div>
                            <div class="col-lg-2 pt-lg-2 text-center">
                                <h5>
                                    <i class="fas fa-user"></i>
                                </h5>
                                <h5 v-if="battle_log.defender.id">
                                    <a href="#" @click.prevent="openUser(battle_log.defender.username)">
                                        @{{ battle_log.defender.username }}
                                    </a>
                                </h5>
                                <h5 v-else>
                                    @{{ battle_log.defender.username }}
                                </h5>
                            </div>
                        </template>
                        <template v-if="battle_log.is_defense">
                            <div class="col-lg-2 text-center text-lg-left">
                                <span class="item item-sm"
                                      :class="battle_log.end.resource_id | item('planet')">
                                    @{{ battle_log.end.name }}
                                </span>
                            </div>
                            <div class="col-lg-4 pt-lg-2 text-center">
                                <h5 class="highlight-danger">
                                    <i class="fas fa-arrow-left"></i>
                                </h5>
                                <h5>
                                    @{{ battle_log.report.title }}
                                </h5>
                                <small>
                                    @{{ battle_log.created_at | fromNow }}
                                </small>
                            </div>
                            <div class="col-lg-2 text-center">
                                <span class="item item-sm"
                                      :class="battle_log.start.resource_id | item('planet')">
                                    @{{ battle_log.start.name }}
                                </span>
                            </div>
                            <div class="col-lg-2 pt-lg-2 text-center">
                                <h5>
                                    <i class="fas fa-user"></i>
                                </h5>
                                <h5>
                                    <a href="#" @click.prevent="openUser(battle_log.attacker.username)">
                                        @{{ battle_log.attacker.username }}
                                    </a>
                                </h5>
                            </div>
                        </template>
                        <div class="col-lg-2 pt-lg-3">
                            <button v-if="canView(battle_log)"
                                    class="btn btn-success btn-block"
                                    type="button"
                                    @click.prevent="view(battle_log)">
                                <i class="fas fa-play"></i>
                                {{ __('messages.battle_view.watch') }}
                            </button>
                            <button v-if="battle_log.can_share"
                                    class="btn btn-block"
                                    :class="battle_log.share ? 'btn-warning' : 'btn-secondary'"
                                    type="button"
                                    :aria-expanded="shared === battle_log.id ? 'true' : 'false'"
                                    @click.prevent="toggleShare(battle_log)">
                                <i class="fas fa-share-alt"></i>
                                {{ __('messages.referral.share') }}
                            </button>
                            <button class="btn btn-primary btn-block"
                                    type="button"
                                    title="{{ __('messages.battle_log.open') }}"
                                    :aria-expanded="isCollapsed(battle_log) ? 'true' : 'false'"
                                    @click.prevent="collapse(battle_log)">
                                <i class="fas fa-book-open"></i>
                                <span class="sr-only">{{ __('messages.battle_log.open') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div v-if="shared === battle_log.id" class="modal-body separator battle-log-share">
                    <img class="art" src="{{ App\Game\NewsManager::image('banner-battle') }}" alt="">
                    <div>
                        <p>{{ __('messages.battle_share.help') }}</p>
                        <p v-if="isShareFailed" class="highlight-danger" role="alert">{{ __('messages.task.failed') }}</p>
                        <template v-if="battle_log.share">
                            @include('partials.share-link', ['data' => 'battle_log.share', 'label' => __('messages.battle_share.link')])
                            <button type="button" class="btn btn-sm btn-danger mt-3" :disabled="isSharing" @click="unshare(battle_log)">
                                <i class="fas fa-unlink"></i> {{ __('messages.battle_share.revoke') }}
                            </button>
                        </template>
                    </div>
                </div>
                <div class="modal-body separator collapse" :class="{show: isCollapsed(battle_log)}">
                    <div class="logbook" :class="`is-${battle_log.report.mood}`">
                        <img class="art" :src="battle_log.report.image" alt="">
                        <div>
                            <small>{{ __('messages.battle_log.entry') }} @{{ battle_log.id }}</small>
                            <h5>@{{ battle_log.report.title }}</h5>
                            <div v-if="battle_log.report.story" class="logbook-story">
                                <img class="art art-sm" :src="battle_log.report.story_image" alt="">
                                <div>
                                    <p>@{{ battle_log.report.story }}</p>
                                    <small><i class="fas fa-robot"></i> {{ __('messages.battle_log.story') }}</small>
                                </div>
                            </div>
                            <dl>
                                <template v-for="entry in battle_log.report.entries">
                                    <dt><i class="fas fa-fw" :class="entry.icon"></i> @{{ entry.title }}</dt>
                                    <dd :class="{'logbook-comment': entry.phase === 'comment'}">@{{ entry.text }}</dd>
                                </template>
                            </dl>
                        </div>
                    </div>
                    <p v-if="battle_log.enemy" class="text-center">
                        {{ __('messages.enemy.damage') }}: <strong class="highlight-success">@{{ battle_log.enemy.damage | number }}</strong>
                        · {{ __('messages.enemy.remaining') }}: <strong>@{{ battle_log.enemy.health | number }}</strong>
                    </p>
                    <div class="row">
                        <div class="col-lg-6">
                            <h5>
                                {{ __('validation.attributes.attacker_units') }}
                            </h5>
                            <div class="attribute-row">
                                <div v-for="unit in battle_log.attacker_units" class="col-3">
                                    <div class="attribute">
                                        <h6>
                                            <span class="item item-sm"
                                                  :class="unit | item('unit')"
                                                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.description}">
                                            </span>
                                        </h6>
                                        <h5>
                                            @{{ unit.quantity | number }}
                                        </h5>
                                        <h5 class="highlight-danger">
                                            @{{ unit.losses | number }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                            <h5 v-if="battle_log.resources.length">
                                {{ __('validation.attributes.defender_resources') }}
                            </h5>
                            <div v-if="battle_log.resources.length" class="attribute-row">
                                <div v-for="resource in battle_log.resources" class="col-3">
                                    <div class="attribute">
                                        <h6>
                                            <span class="item item-sm"
                                                  :class="resource | item('resource')"
                                                  v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.description}">
                                            </span>
                                        </h6>
                                        <h5>
                                            @{{ resource.quantity | number }}
                                        </h5>
                                        <h5 class="highlight-danger">
                                            @{{ resource.losses | number }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <h5 v-if="battle_log.defender_units.length">
                                {{ __('validation.attributes.defender_units') }}
                            </h5>
                            <div v-if="battle_log.defender_units.length" class="attribute-row">
                                <div v-for="unit in battle_log.defender_units" class="col-3">
                                    <div class="attribute">
                                        <h6>
                                            <span class="item item-sm"
                                                  :class="unit | item('unit')"
                                                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.description}">
                                            </span>
                                        </h6>
                                        <h5>
                                            @{{ unit.quantity | number }}
                                        </h5>
                                        <h5 class="highlight-danger">
                                            @{{ unit.losses | number }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                            <h5 v-if="battle_log.buildings.length">
                                {{ __('validation.attributes.defender_buildings') }}
                            </h5>
                            <div v-if="battle_log.buildings.length" class="attribute-row">
                                <div v-for="building in battle_log.buildings" class="col-3">
                                    <div class="attribute">
                                        <h6>
                                            <span class="item item-sm"
                                                  :class="building | item('building')"
                                                  v-popover="{placement: 'top', trigger: 'hover', title: building.name, content: building.description}">
                                            </span>
                                        </h6>
                                        <h5>
                                            @{{ building.level | number }}
                                        </h5>
                                        <h5 class="highlight-danger">
                                            @{{ building.losses | number }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            @include('partials.pager')
        </template>
    </div>
</battle-log>
