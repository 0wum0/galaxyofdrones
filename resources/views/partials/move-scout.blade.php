<div v-if="isScoutType" class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title">
            {{ __('messages.movement.scout') }}
        </h5>
        <button type="button" class="close" data-dismiss="modal">
            &times;
        </button>
    </div>
    @include('partials.time')
    @include('partials.move-origin')
    @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'commanderId'])
    <div class="modal-body separator">
        <div class="row info-row">
            <div class="col-md-6 text-center">
                <span class="item" :class="scoutUnit | item('unit')"></span>
            </div>
            <div class="col-md-6">
                <h5>
                    @{{ scoutUnit.name }}
                </h5>
                <p>
                    @{{ scoutUnit.description }}
                </p>
                <div v-if="choices(scoutUnits, scoutUnit).length" class="unit-choice">
                    <button v-for="unit in choices(scoutUnits, scoutUnit)"
                            :key="unit.id"
                            type="button"
                            class="nav-link"
                            :class="{active: unit === scoutUnit}"
                            :aria-pressed="unit === scoutUnit ? 'true' : 'false'"
                            @click="scoutId = unit.id">
                        <span class="item item-sm" :class="unit | item('unit')">@{{ unit.name }}</span>
                        <small>@{{ unitQuantity(unit) | number }}</small>
                    </button>
                </div>
                <div v-if="selected.post" class="fairness-notice">
                    <img class="art" src="{{ App\Game\NewsManager::image('spy-post') }}" alt="">
                    <div>
                        <div v-if="!selected.post.error" class="custom-control custom-checkbox">
                            <input id="scout-post" v-model="hasPost" type="checkbox" class="custom-control-input">
                            <label class="custom-control-label" for="scout-post">
                                {{ __('messages.espionage.plant') }} (<i class="fas fa-bolt"></i> @{{ selected.post.cost | number }})
                            </label>
                        </div>
                        <p v-else class="highlight-warning">@{{ selected.post.error }}</p>
                        <small>{{ __('messages.espionage.plant_help') }}</small>
                    </div>
                </div>
                <div class="attribute-row">
                    <div class="col-lg-6">
                        <div class="form-group">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <button class="btn btn-primary btn-block"
                                            type="button"
                                            @click="setTotalUnit(scoutUnit)">
                                        <i class="fas fa-clipboard-check"></i>
                                    </button>
                                </div>
                                <input class="form-control"
                                       type="number"
                                       min="1"
                                       :max="unitQuantity(scoutUnit)"
                                       :placeholder="unitQuantity(scoutUnit) | bracket"
                                       v-model.number="quantity[scoutUnit.id]">
                                <span class="input-group-append">
                                    <button class="btn btn-primary btn-block"
                                            type="button"
                                            @click="scout()"
                                            :disabled="isSubmitted || !canScout">
                                        {{ __('messages.movement.scout') }}
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
