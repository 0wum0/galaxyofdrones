@inject('menu', 'App\Game\MenuManager')
<sidebar planet-url="{{ route('api_planet') }}"
         planet-name-url="{{ route('api_planet_name_update') }}"
         user-current-url="{{ route('api_user_current_update', '__planet__') }}"
         :groups='@json($menu->groups(), JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)'
         :start-locked='@json(app(App\Game\NewcomerManager::class)->locked(auth()->user()))'
         :default-pins='@json($menu::DEFAULT_PINS)'
         :max-pins="{{ $menu::MAX_PINS }}" inline-template>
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
        <nav class="sidebar-nav" ref="nav">
            <button type="button"
                    class="menu-link is-toggle"
                    :class="{active: isActive}"
                    :aria-expanded="isActive ? 'true' : 'false'"
                    @click="toggle()">
                <i :class="{'fas fa-bars': !isActive, 'fas fa-times': isActive}"></i>
                <span @class(['is-long' => mb_strlen(__('messages.menu.details')) > 9])>{{ __('messages.menu.details') }}</span>
            </button>
            <router-link :to="{name: 'home'}" data-guide="home"
                         class="menu-link"
                         :class="{active: isRouteName('home')}"
                         @click.native="closeGroup()">
                <i class="fas fa-globe-americas"></i>
                <span @class(['is-long' => mb_strlen(__('messages.menu.planet')) > 9])>{{ __('messages.menu.planet') }}</span>
            </router-link>
            <router-link v-if="!isLocked('starmap')" :to="{name: 'starmap'}" data-guide="starmap"
                         class="menu-link"
                         :class="{active: isRouteName('starmap')}"
                         @click.native="closeGroup()">
                <i class="fas fa-satellite-dish"></i>
                <span @class(['is-long' => mb_strlen(__('messages.menu.map')) > 9])>{{ __('messages.menu.map') }}</span>
            </router-link>
            <hr>
            <button v-for="group in visibleGroups"
                    :key="group.key"
                    type="button"
                    class="menu-link"
                    :class="[`is-${group.key}`, {open: openKey === group.key}]"
                    :aria-expanded="openKey === group.key ? 'true' : 'false'"
                    @click="toggleGroup(group)">
                <i class="fas" :class="group.icon"></i>
                <span :class="{'is-long': group.name.length > 9}">@{{ group.name }}</span>
                <b v-if="groupBadge(group)" class="notification" :class="{'is-online': groupBadge(group).isOnline}" v-cloak>@{{ groupBadge(group).count }}</b>
            </button>
            <hr v-if="pinnedItems.length">
            <button v-for="item in pinnedItems"
                    :key="`pin-${item.key}`"
                    type="button"
                    class="menu-link is-pin"
                    :class="`is-${item.group}`"
                    :title="item.name"
                    :aria-label="item.name"
                    @click="openItem(item)">
                <i class="fas" :class="item.icon"></i>
                <span :class="{'is-long': item.short.length > 9}">@{{ item.short }}</span>
                <b v-if="badges[item.key]" class="notification" :class="{'is-online': badges[item.key].isOnline}" v-cloak>@{{ badges[item.key].count }}</b>
            </button>
        </nav>
        <div v-if="openKey" class="menu-backdrop" @click="closeGroup()"></div>
        <section v-for="group in visibleGroups"
                 v-show="openKey === group.key"
                 :key="`panel-${group.key}`"
                 class="menu-panel"
                 :class="`is-${group.key}`"
                 :aria-label="group.name" v-cloak>
            <header>
                <i class="fas" :class="group.icon"></i>
                <h5>@{{ group.name }}</h5>
                <button type="button" class="close" aria-label="{{ __('messages.menu.close') }}" @click="closeGroup()">&times;</button>
            </header>
            <div class="menu-tiles">
                <div v-for="item in group.items" :key="item.key" class="menu-tile" :data-guide="item.key">
                    <button type="button" class="menu-open" @click="openItem(item)">
                        <span class="menu-art" :style="wasOpen[group.key] && {backgroundImage: `url('${item.image}')`}">
                            <b v-if="badges[item.key]" class="notification" :class="{'is-online': badges[item.key].isOnline}">@{{ badges[item.key].count }}</b>
                        </span>
                        <strong>@{{ item.name }}</strong>
                        <small>@{{ item.hint }}</small>
                    </button>
                    <button type="button"
                            class="menu-pin"
                            :class="{active: isPinned(item)}"
                            :aria-pressed="isPinned(item) ? 'true' : 'false'"
                            :aria-label="(isPinned(item) ? '{{ __('messages.menu.unpin') }}' : '{{ __('messages.menu.pin') }}').replace(':name', item.name)"
                            @click="togglePin(item)">
                        <i class="fas fa-thumbtack"></i>
                    </button>
                </div>
            </div>
            <p class="menu-help" :class="{'text-warning': isPinFull}" role="status">
                <i class="fas fa-thumbtack"></i>
                <template v-if="isPinFull">{{ __('messages.menu.pin_full', ['count' => $menu::MAX_PINS]) }}</template>
                <template v-else>{{ __('messages.menu.pin_hint', ['count' => $menu::MAX_PINS]) }}</template>
            </p>
            <p v-if="locked.length" class="menu-help menu-locked">
                <i class="fas fa-lock"></i>
                {{ __('messages.unlock.more') }}
                <button type="button" class="btn btn-link btn-sm" @click="unlockAll()">{{ __('messages.unlock.all') }}</button>
            </p>
        </section>
    </div>
</sidebar>
