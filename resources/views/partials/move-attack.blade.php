<div v-if="isAttackType" class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title">
            {{ __('messages.movement.attack') }}
        </h5>
        <button type="button" class="close" data-dismiss="modal">
            &times;
        </button>
    </div>
    @include('partials.time')
    @include('partials.move-origin')
    @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'commanderId'])
    @include('partials.presets')
    <div v-if="selected.enemy" class="modal-body separator text-center">
        {{ __('messages.enemy.power') }}:
        <strong :class="attackPower >= selected.enemy.health ? 'highlight-success' : 'highlight-warning'">@{{ attackPower | number }}</strong>
        / {{ __('messages.enemy.strength') }}: <strong>@{{ selected.enemy.health | number }}</strong>
        <br>
        <small v-if="selected.enemy.is_boss">{{ __('messages.enemy.boss_hint') }}</small>
        <small v-else-if="selected.enemy.is_campaign">{{ __('messages.campaign.hint') }}</small>
        <small v-else-if="selected.enemy.is_titan">{{ __('messages.titan.hint') }}</small>
        <small v-else-if="selected.enemy.is_swarm">{{ __('messages.invasion.hint') }}</small>
        <small v-else>{{ __('messages.enemy.pirate_hint') }}</small>
    </div>
    <div class="modal-body separator">
        <div class="item-input-row">
            <div class="col-md-4 col-lg-3" v-for="unit in fighterUnits">
                <span class="item item-sm"
                      :class="unit | item('unit')"
                      v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.description}">
                    @{{ unit.name }}
                </span>
                <div class="form-group">
                    <div class="input-group">
                        <div class="input-group-btn" @click="setTotalUnit(unit)">
                            <button class="btn btn-primary btn-block">
                                <i class="fas fa-clipboard-check"></i>
                            </button>
                        </div>
                        <input class="form-control"
                               type="number"
                               min="1"
                               :max="unitQuantity(unit)"
                               :placeholder="unitQuantity(unit) | bracket"
                               v-model.number="quantity[unit.id]">
                    </div>
                </div>
            </div>
        </div>
    </div>
    @if (config('game.forecast.is_enabled'))
        @include('partials.forecast')
    @endif
    <div class="modal-body separator">
        <div class="row">
            <div class="col-lg-4 offset-lg-4">
                <button class="btn btn-danger btn-block"
                        type="button"
                        @click="attack()"
                        :disabled="isSubmitted || !hasFighterUnits">
                    {{ __('messages.movement.attack') }}
                </button>
            </div>
        </div>
    </div>
</div>
