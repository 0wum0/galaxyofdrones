<div class="modal-body separator">
    <div class="row info-row">
        <div class="col-lg-6 text-center">
            <span class="item" :class="transporterUnit | item('unit')"></span>
        </div>
        <div class="col-lg-6">
            <h5>
                @{{ transporterUnit.name }}
            </h5>
            <p>
                @{{ transporterUnit.description }}
            </p>
            <div v-if="choices(transporterUnits, transporterUnit).length" class="unit-choice">
                <button v-for="unit in choices(transporterUnits, transporterUnit)"
                        :key="unit.id"
                        type="button"
                        class="nav-link"
                        :class="{active: unit === transporterUnit}"
                        :aria-pressed="unit === transporterUnit ? 'true' : 'false'"
                        @click="transporterId = unit.id">
                    <span class="item item-sm" :class="unit | item('unit')">@{{ unit.name }}</span>
                    <small>@{{ unitQuantity(unit) | number }}</small>
                </button>
            </div>
            <div class="attribute-row">
                <div class="col-lg-6">
                    <div class="attribute">
                        <h6>
                            {{ __('messages.required_quantity') }}
                        </h6>
                        <h5>
                            @{{ transporterQuantity }} / @{{ unitQuantity(transporterUnit) }}
                        </h5>
                    </div>
                </div>
            </div>
            <ul v-if="!isMove" class="list-inline">
                <li v-if="planet.is_capital"
                    class="list-inline-item"
                    v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.trade_time') }}'}">
                    <i class="far fa-clock"></i>
                    {{ __('messages.instant') }}
                </li>
                <li v-else
                    class="list-inline-item"
                    v-popover="{placement: 'top', trigger: 'hover', content: '{{ __('validation.attributes.trade_time') }}'}">
                    <i class="far fa-clock"></i>
                    @{{ travelTime | timer }}
                </li>
            </ul>
            <div class="attribute-row">
                <div class="col-lg-6">
                    <div class="form-group">
                        <button class="btn btn-success btn-block"
                                @click="transport()"
                                :disabled="!canTransport">
                            {{ __('messages.movement.transport') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal-body separator">
    <div class="item-input-row">
        <div class="col-md-4 col-lg-3" v-for="resource in planet.resources">
            <span class="item item-sm"
                  :class="resource | item('resource')"
                  v-popover="{placement: 'top', trigger: 'hover', title: resource.name, content: resource.description}">
                @{{ resource.name }}
            </span>
            <div class="form-group">
                <div class="input-group">
                    <div class="input-group-prepend" @click="setTotalResource(resource)">
                        <button class="btn btn-primary btn-block">
                            <i class="fas fa-clipboard-check"></i>
                        </button>
                    </div>
                    <input class="form-control"
                           type="number"
                           min="1"
                           :max="resourceQuantity(resource)"
                           :placeholder="resourceQuantity(resource) | bracket"
                           v-model.number="quantity[resource.id]">
                </div>
            </div>
        </div>
    </div>
</div>
<div v-if="(isMove || !planet.is_capital) && escortUnits.length" class="modal-body separator">
    <div class="fairness-notice">
        <img class="art" src="{{ App\Game\NewsManager::image('fleet-escort') }}" alt="">
        <div>
            <h5>{{ __('messages.fleet.escort') }}</h5>
            <p>{{ __('messages.fleet.escort_hint') }}</p>
        </div>
    </div>
    <div class="item-input-row">
        <div class="col-md-4 col-lg-3" v-for="unit in escortUnits">
            <span class="item item-sm"
                  :class="unit | item('unit')"
                  v-popover="{placement: 'top', trigger: 'hover', title: unit.name, content: unit.description}">
                @{{ unit.name }}
            </span>
            <div class="form-group">
                <div class="input-group">
                    <div class="input-group-prepend" @click="setTotalEscort(unit)">
                        <button class="btn btn-primary btn-block">
                            <i class="fas fa-clipboard-check"></i>
                        </button>
                    </div>
                    <input class="form-control"
                           type="number"
                           min="0"
                           :max="unitQuantity(unit)"
                           :placeholder="unitQuantity(unit) | bracket"
                           v-model.number="escort[unit.id]">
                </div>
            </div>
        </div>
    </div>
</div>
