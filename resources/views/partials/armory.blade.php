<armory :is-enabled="isEnabled && isSelectedTab('armory')"
        url="{{ route('api_expedition') }}"
        store-url="{{ route('api_expedition_store', '__expedition__') }}" inline-template>
    <div v-if="isEnabled" class="armory">
        <fairness url="{{ route('api_fairness') }}" inline-template>
            <div v-if="data && data.is_upkeep_enabled" class="modal-body separator">
                <div class="fairness-notice">
                    <img class="art" src="{{ App\Game\NewsManager::image('fairness-upkeep') }}" alt="">
                    <div>
                        <h5>{{ __('messages.fairness.upkeep') }}</h5>
                        <p>{{ __('messages.fairness.upkeep_help', ['free' => number_format(config('game.fairness.upkeep_free'), 0, ',', app()->getLocale() === 'de' ? '.' : ',')]) }}</p>
                        <p>
                            {{ __('messages.fairness.fleet_supply') }}: <strong>@{{ data.fleet_supply | number }}</strong><br>
                            {{ __('messages.fairness.upkeep_cost') }}:
                            <strong :class="data.upkeep_rate ? 'highlight-warning' : 'highlight-success'"><i class="fas fa-bolt"></i> @{{ data.upkeep_rate | number }}</strong>
                        </p>
                    </div>
                </div>
            </div>
        </fairness>
        <div class="armory-summary modal-body separator text-center">
            <h6>{{ __('messages.movement.on_mothership') }}</h6>
            <span v-for="unit in data.units"
                  class="item item-sm"
                  :class="unit | item('unit')"
                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.quantity}">
                @{{ unit.quantity | number }}
            </span>
        </div>
        <div class="armory-summary modal-body separator text-center">
            <h6>{{ __('messages.movement.on_capital') }}</h6>
            <span v-for="unit in data.units"
                  class="item item-sm"
                  :class="unit | item('unit')"
                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.planet_quantity}">
                @{{ unit.planet_quantity | number }}
            </span>
            <p class="summary-hint">{{ __('messages.movement.armory_hint') }}</p>
        </div>
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center">
                {{ __('messages.expedition.empty') }}
            </p>
        </div>
        <completion v-else v-for="expedition in data.expeditions"
                    :key="expedition.id"
                    :completion="expedition"
                    :available="available"
                    :is-completable="isCompletable"
                    :store="store" inline-template>
            <div class="modal-body separator">
                <div class="completion">
                    <div class="completion-head">
                        <span class="completion-time"><i class="far fa-clock"></i> @{{ remaining | timer }}</span>
                        <span class="completion-reward">
                            <span v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.experience') }}'}">
                                <i class="fas fa-flask"></i> @{{ completion.experience | number | sign(completion.experience) }}
                            </span>
                            <span class="highlight-warning" v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('messages.solarion.name') }}'}">
                                <i class="far fa-sun"></i> @{{ completion.solarion | number | sign(completion.solarion) }}
                            </span>
                        </span>
                    </div>
                    <ul class="completion-goals">
                        <li class="completion-goal">
                            <span class="completion-item"><span class="item item-sm star"></span></span>
                            <strong class="completion-info">@{{ completion.star }}</strong>
                        </li>
                        <li v-for="unit in completion.units" :key="unit.id" class="completion-goal" :class="{done: available(unit) >= unit.quantity}">
                            <span class="completion-item"><span class="item item-sm" :class="unit | item('unit')"></span></span>
                            <span class="completion-info">
                                <span class="completion-line">
                                    <strong>@{{ unit.name }}</strong>
                                    <span class="completion-amount">
                                        @{{ available(unit) | number }} / @{{ unit.quantity | number }}
                                        <i v-if="available(unit) >= unit.quantity" class="fas fa-check"></i>
                                    </span>
                                </span>
                                <span class="progress">
                                    <span class="progress-bar" :style="{width: `${Math.min(100, (available(unit) / unit.quantity) * 100)}%`}"></span>
                                </span>
                            </span>
                        </li>
                    </ul>
                    <button class="btn btn-success btn-block"
                            :disabled="!isCompletable(completion)"
                            @click="store(completion)">
                        {{ __('messages.complete') }}
                    </button>
                </div>
            </div>
        </completion>
    </div>
</armory>
