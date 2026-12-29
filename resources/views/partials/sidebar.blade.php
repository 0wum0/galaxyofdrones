<sidebar planet-url="{{ route('api_planet') }}"
         planet-name-url="{{ route('api_planet_name_update') }}"
         user-current-url="{{ route('api_user_current_update', '__planet__') }}" inline-template>
    <div class="sidebar" :class="{active: isActive}">
        <div class="sidebar-content" ref="scrollbar">
            <div class="sidebar-block" v-cloak>
                <input v-if="isEditActive"
                       class="form-control"
                       v-model="name"
                       ref="name"
                       :placeholder="data.name"
                       @blur="renamePlanet()"
                       @keyup.13="renamePlanet()">
                <div v-else class="input-group">
                    <select class="form-control" v-model="selected">
                        <option :value="planet.id" v-for="planet in data.planets">
                            @{{ planet.name }}
                        </option>
                    </select>
                    <div class="input-group-append">
                        <button class="btn btn-success"
                                href="#"
                                @click.prevent="toggleEdit()">
                            <i class="fas fa-pencil-alt"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="sidebar-block" v-cloak>
                <div class="attribute-row">
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.mining_rate') }}
                            </h6>
                            <h5>
                                @{{ data.mining_rate }}
                            </h5>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.production_rate') }}
                            </h6>
                            <h5>
                                @{{ data.production_rate }}
                            </h5>
                        </div>
                    </div>
                </div>
                <div class="attribute-row">
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.incoming') }}
                            </h6>
                            <h5 v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('messages.movement.all') }}'}">
                                <i class="fas fa-rocket"></i>
                                @{{ data.incoming_movement }}
                            </h5>
                            <h5 class="highlight-danger"
                                v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('messages.movement.attack_only') }}'}">
                                <i class="fas fa-crosshairs"></i>
                                @{{ data.incoming_attack_movement }}
                            </h5>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.outgoing') }}
                            </h6>
                            <h5 v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('messages.movement.all') }}'}">
                                <i class="fas fa-rocket"></i>
                                @{{ data.outgoing_movement }}
                            </h5>
                            <h5 class="highlight-warning"
                                v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('messages.movement.attack_scout_only') }}'}">
                                <i class="fas fa-crosshairs"></i>
                                @{{ data.outgoing_attack_movement }}
                            </h5>
                        </div>
                    </div>
                </div>
                <div class="attribute-row">
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.construction') }}
                            </h6>
                            <h5>
                                @{{ data.construction }}
                            </h5>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.upgrade') }}
                            </h6>
                            <h5>
                                @{{ data.upgrade }}
                            </h5>
                        </div>
                    </div>
                </div>
                <div class="attribute-row">
                    <div class="col-12">
                        <div class="attribute">
                            <h6>
                                {{ __('validation.attributes.training') }}
                            </h6>
                            <h5>
                                @{{ data.training }}
                            </h5>
                        </div>
                    </div>
                </div>
            </div>
            <div class="sidebar-block" v-cloak>
                <div class="progress"
                     v-popover="{trigger: 'hover', title: '{{ __('messages.resource.plural') }}', content: resourceLabel}">
                    <div class="progress-bar"
                         :class="{'bg-success': !isResourceFull, 'bg-danger': isResourceFull}"
                         :style="{width: resourceProgress}"></div>
                </div>
                <div class="item-row">
                    <div class="col-3" v-for="resource in data.resources">
                        <span class="item item-sm"
                              :class="resource | item('resource')"
                              v-popover="{trigger: 'hover', title: resource.name, content: resourceValue(resource)}">
                            @{{ resourceQuantity(resource) | number }}
                        </span>
                    </div>
                    <div class="col-3">
                        <span class="item item-sm solarion"
                              v-popover="{trigger: 'hover', title: '{{ __('messages.solarion.name') }}', content: data.solarion}">
                            @{{ data.solarion | number }}
                        </span>
                    </div>
                </div>
            </div>
            <div class="sidebar-block" v-cloak>
                <div class="progress progress-unit"
                     v-popover="{trigger: 'hover', title: '{{ __('messages.unit.plural') }}', content: unitLabel}">
                    <div class="progress-bar bg-success"
                         :class="{'bg-success': !isUnitFull, 'bg-danger': isUnitFull}"
                         :style="{width: unitProgress}"></div>
                    <div class="progress-bar bg-warning"
                         :style="{width: unitTrainingProgress}"></div>
                </div>
                <div class="item-row">
                    <div class="col-3" v-for="unit in data.units">
                        <button v-if="isTraining(unit)" key="training" type="button"
                                class="item item-sm item-training"
                                :class="unit | item('unit')"
                                :aria-label="`${unit.name}: {{ __('messages.progress.running') }}`"
                                @click="openUnitProgress(unit)">
                            <i class="fas fa-clock"></i>
                            @{{ unit.quantity | number }}
                        </button>
                        <span v-else key="idle" class="item item-sm"
                              :class="unit | item('unit')"
                              v-popover="{trigger: 'hover', title: unit.name, content: unit.quantity}">
                            @{{ unit.quantity | number }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div class="sidebar-nav">
            <ul class="nav nav-pills flex-column">
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       @click.prevent="toggle()">
                        <i :class="{'fas fa-bars': !isActive, 'fas fa-times': isActive}"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <router-link :to="{name: 'home'}" data-guide="home"
                                 class="nav-link"
                                 :class="{active: isRouteName('home')}">
                        <i class="fas fa-globe-americas"></i>
                    </router-link>
                </li>
                <li class="nav-item">
                    <router-link :to="{name: 'starmap'}" data-guide="starmap"
                                 class="nav-link"
                                 :class="{active: isRouteName('starmap')}">
                        <i class="fas fa-satellite-dish"></i>
                    </router-link>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       data-guide="mothership" @click.prevent="openMothership()">
                        <i class="fas fa-rocket"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.news.singular') }}"
                       data-guide="news" @click.prevent="openNews()">
                        <i class="fas fa-newspaper"></i>
                        <span v-if="newsCount" class="notification" v-cloak>@{{ newsCount }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       data-guide="trophy" @click.prevent="openTrophy()">
                        <i class="fas fa-trophy"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.task.plural') }}"
                       data-guide="task" @click.prevent="openTask()">
                        <i class="fas fa-tasks"></i>
                        <span v-if="taskCount" class="notification" v-cloak>@{{ taskCount }}</span>
                    </a>
                </li>
                @if (App\Game\CampaignManager::isEnabled())
                    <li class="nav-item">
                        <a class="nav-link"
                           href="#"
                           title="{{ __('messages.campaign.title') }}"
                           data-guide="campaign" @click.prevent="openCampaign()">
                            <i class="fas fa-book-open"></i>
                            <span v-if="hasCampaign" class="notification" v-cloak>1</span>
                        </a>
                    </li>
                @endif
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.alliance.singular') }}"
                       data-guide="alliance" @click.prevent="openAlliance()">
                        <i class="fas fa-users"></i>
                        <span v-if="allianceCount" class="notification" v-cloak>@{{ allianceCount }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.empire.title') }}"
                       @click.prevent="openEmpire()">
                        <i class="fas fa-th-large"></i>
                    </a>
                </li>
                @if (config('game.pass.is_enabled'))
                    <li class="nav-item">
                        <a class="nav-link"
                           :class="{unread: passCount > 0}"
                           href="#"
                           title="{{ __('messages.pass.title') }}"
                           @click.prevent="openPass()">
                            <i class="fas fa-ticket-alt"></i>
                            <span v-if="passCount" class="notification" v-cloak>@{{ passCount }}</span>
                        </a>
                    </li>
                @endif
                @if (config('game.skin.is_enabled'))
                    <li class="nav-item">
                        <a class="nav-link"
                           href="#"
                           title="{{ __('messages.skin.title') }}"
                           @click.prevent="openSkins()">
                            <i class="fas fa-paint-roller"></i>
                        </a>
                    </li>
                @endif
                @if (config('game.commander.is_enabled'))
                    <li class="nav-item">
                        <a class="nav-link"
                           href="#"
                           title="{{ __('messages.commander.title') }}"
                           @click.prevent="openCommanders()">
                            <i class="fas fa-user-astronaut"></i>
                        </a>
                    </li>
                @endif
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.fleets.title') }}"
                       @click.prevent="openFleets()">
                        <i class="fas fa-space-shuttle"></i>
                        <span v-if="threatCount" key="threats" class="notification" title="{{ __('messages.fleets.threats') }}" v-cloak>@{{ threatCount }}</span>
                        <span v-else-if="fleetCount" key="own" class="notification is-online" title="{{ __('messages.fleets.own') }}" v-cloak>@{{ fleetCount }}</span>
                    </a>
                </li>
                @if (config('game.friend.is_enabled'))
                    <li class="nav-item">
                        <a class="nav-link"
                           href="#"
                           title="{{ __('messages.friend.title') }}"
                           @click.prevent="openFriends()">
                            <i class="fas fa-user-friends"></i>
                            <span v-if="friendRequestCount" key="requests" class="notification" v-cloak>@{{ friendRequestCount }}</span>
                            <span v-else-if="friendGiftCount" key="gifts" class="notification" title="{{ __('messages.friend.gift_waiting') }}" v-cloak>@{{ friendGiftCount }}</span>
                            <span v-else-if="friendOnlineCount" key="online" class="notification is-online" title="{{ __('messages.friend.online_count') }}" v-cloak>@{{ friendOnlineCount }}</span>
                        </a>
                    </li>
                @endif
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.market.singular') }}"
                       data-guide="market" @click.prevent="openMarket()">
                        <i class="fas fa-store"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.contract.singular') }}"
                       data-guide="contract" @click.prevent="openContract()">
                        <i class="fas fa-handshake"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.enemy.plural') }}"
                       data-guide="enemy" @click.prevent="openEnemy()">
                        <i class="fas fa-skull-crossbones"></i>
                        <span v-if="enemyCount" class="notification" v-cloak>@{{ enemyCount }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.espionage.title') }}"
                       data-guide="espionage" @click.prevent="openEspionage()">
                        <i class="fas fa-user-secret"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.season.plural') }}"
                       data-guide="season" @click.prevent="openSeason()">
                        <i class="fas fa-hourglass-half"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('faq.title') }}"
                       data-guide="faq" @click.prevent="openFaq()">
                        <i class="fas fa-question-circle"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.lexicon.title') }}"
                       data-guide="lexicon" @click.prevent="openLexicon()">
                        <i class="fas fa-atlas"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.bug.title') }}"
                       @click.prevent="reportBug()">
                        <i class="fas fa-bug"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       href="#"
                       title="{{ __('messages.ticket.title') }}"
                       data-guide="support" @click.prevent="openHelpdesk()">
                        <i class="fas fa-life-ring"></i>
                        <span v-if="supportCount + teamCount" class="notification" v-cloak>@{{ supportCount + teamCount }}</span>
                    </a>
                </li>
                @if (config('game.referral.is_enabled') && ! App\Support\Universe::isSeason())
                    <li class="nav-item">
                        <a class="nav-link"
                           href="#"
                           title="{{ __('messages.referral.title') }}"
                           @click.prevent="openReferral()">
                            <i class="fas fa-user-plus"></i>
                            <span v-if="referralCount" class="notification" v-cloak>@{{ referralCount }}</span>
                        </a>
                    </li>
                @endif
            </ul>
        </div>
    </div>
</sidebar>
