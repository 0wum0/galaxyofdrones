@php
    $translations = Illuminate\Support\Arr::only(__('messages.market'), ['failed', 'confirm', 'buy', 'cancel', 'bought', 'offered', 'withdrawn'])
        + ['energy' => __('validation.attributes.energy')];
@endphp
<market url="{{ route('api_market') }}"
        buy-url="{{ route('api_market_buy', '__offer__') }}"
        destroy-url="{{ route('api_market_destroy', '__offer__') }}"
        :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="market modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.market.singular') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <template v-if="isLoaded">
                    <div class="modal-body">
                        <ul class="nav nav-tabs nav-fill">
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('buy')}" href="#" @click.prevent="selectTab('buy')">
                                    {{ __('messages.market.buy') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('sell')}" href="#" @click.prevent="selectTab('sell')">
                                    {{ __('messages.market.sell') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('own')}" href="#" @click.prevent="selectTab('own')">
                                    {{ __('messages.market.own_offers') }} (@{{ data.own_count }})
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-market') }}')">
                        <p>{{ __('messages.market.banner') }}</p>
                    </div>
                    <div class="modal-body separator">
                        <p v-if="!data.is_enabled" class="highlight-warning mb-0">{{ __('messages.market.disabled') }}</p>
                        <p v-else-if="isSelectedTab('buy')" class="mb-0">{{ __(config('game.market.has_delivery') ? 'messages.market.help_delivery' : 'messages.market.help_buy') }}</p>
                        <p v-else-if="isSelectedTab('sell')" class="mb-0">{{ __('messages.market.help_sell') }}</p>
                        <p v-else class="mb-0">{{ __('messages.market.help_own') }}</p>
                        <p class="highlight-warning mb-0 mt-2"><i class="fas fa-bolt"></i> @{{ format(data.energy) }}</p>
                    </div>
                    <div v-if="notice || error('offer')" class="modal-body separator">
                        <p v-if="notice" class="highlight-success mb-0" role="status">@{{ notice }}</p>
                        <p v-else class="highlight-danger mb-0" role="alert">@{{ error('offer') }}</p>
                    </div>

                    <form v-if="isSelectedTab('sell')" class="modal-body separator" method="post" @submit.prevent="offer()">
                        <p v-if="!sellable.length" class="text-center mb-0">{{ __('messages.market.nothing') }}</p>
                        <template v-else>
                            <div class="form-group">
                                <label for="market-item">{{ __('messages.market.filter') }}</label>
                                <select id="market-item" class="form-control" v-model="form.key" @change="selectItem()" required>
                                    <option v-for="item in sellable" :key="item.key" :value="item.key">
                                        @{{ item.name }} (@{{ format(item.available) }})
                                    </option>
                                </select>
                            </div>
                            <template v-if="selected">
                                <div class="form-group">
                                    <label for="market-quantity">{{ __('messages.market.quantity') }}</label>
                                    <div class="input-group">
                                        <input id="market-quantity" class="form-control" type="number" min="1" step="1" required
                                               :max="selected.available"
                                               v-model.number="form.quantity"
                                               @input="suggest()">
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-primary" @click="selectAll()">{{ __('messages.market.all_quantity') }}</button>
                                        </div>
                                    </div>
                                    <small v-if="error('quantity')" class="highlight-danger" role="alert">@{{ error('quantity') }}</small>
                                </div>
                                <div class="form-group">
                                    <label for="market-price">{{ __('messages.market.price') }}</label>
                                    <input id="market-price" class="form-control" type="number" step="1" required
                                           :min="minPrice"
                                           :max="maxPrice"
                                           v-model.number="form.price"
                                           @input="isPriceEdited = true">
                                    <small v-if="error('price')" class="highlight-danger" role="alert">@{{ error('price') }}</small>
                                    <small v-else>{{ __('messages.market.allowed') }}: @{{ format(minPrice) }} – @{{ format(maxPrice) }}</small>
                                </div>
                                <p>
                                    {{ __('messages.market.income') }}:
                                    <span class="highlight-warning"><i class="fas fa-bolt"></i> @{{ format(income) }}</span>
                                    <small>(@{{ feeLabel }} {{ __('messages.market.fee') }})</small>
                                </p>
                                <button type="submit" class="btn btn-success btn-block" :disabled="isSubmitted || !data.is_enabled">
                                    {{ __('messages.market.offer') }}
                                </button>
                            </template>
                        </template>
                    </form>

                    <template v-else>
                        <div v-if="isSelectedTab('buy')" class="modal-body separator">
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label for="market-filter">{{ __('messages.market.filter') }}</label>
                                    <select id="market-filter" class="form-control" v-model="item">
                                        <option value="">{{ __('messages.market.all') }}</option>
                                        <option value="resource">{{ __('messages.market.resources') }}</option>
                                        <option value="unit">{{ __('messages.market.units') }}</option>
                                        <option v-for="entry in data.items" :key="entry.key" :value="entry.key">@{{ entry.name }}</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="market-sort">{{ __('messages.market.sort') }}</label>
                                    <select id="market-sort" class="form-control" v-model="sort">
                                        <option value="new">{{ __('messages.market.newest') }}</option>
                                        <option value="price">{{ __('messages.market.cheapest') }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div v-if="!offers.length" class="modal-body separator text-center">
                            <template v-if="isSelectedTab('buy') && offerId">{{ __('messages.market.gone') }}</template>
                            <template v-else-if="isSelectedTab('buy')">{{ __('messages.market.empty') }}</template>
                            <template v-else>{{ __('messages.market.own_empty') }}</template>
                        </div>
                        <div v-if="offerId && isSelectedTab('buy')" class="modal-body separator text-center">
                            <button type="button" class="btn btn-sm btn-primary" @click="showAll()">{{ __('messages.market.show_all') }}</button>
                        </div>
                        <div v-for="item in offers" :key="item.id" class="modal-body separator tile">
                            <div class="market-offer">
                                <span class="item item-sm" :class="item.item | item(item.kind)"></span>
                                <div class="task-text">
                                    <strong>@{{ format(item.quantity) }} @{{ item.item.name }}</strong>
                                    <div class="highlight-warning">
                                        <i class="fas fa-bolt"></i> @{{ format(item.price) }}
                                        <small>(@{{ format(item.unit_price) }} {{ __('messages.market.per_piece') }})</small>
                                    </div>
                                    <small v-if="item.is_own">{{ __('messages.market.income') }}: @{{ format(item.income) }}</small>
                                    <small v-else><i class="fas fa-user"></i> @{{ item.username }}</small>
                                    <small>{{ __('messages.market.expires') }} @{{ item.expires_at | fromNow }}</small>
                                </div>
                                @if (App\Game\ChatManager::isEnabled())
                                    <button type="button" class="btn btn-sm btn-secondary" title="{{ __('messages.chat.link.share') }}" aria-label="{{ __('messages.chat.link.share') }}" @click="share(item)">
                                        <i class="fas fa-satellite-dish"></i>
                                    </button>
                                @endif
                                <button v-if="item.is_own" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="withdraw(item)">
                                    {{ __('messages.market.withdraw') }}
                                </button>
                                <button v-else type="button" class="btn btn-sm btn-success"
                                        :disabled="isSubmitted || !data.is_enabled || item.price > data.energy"
                                        @click="buy(item)">
                                    {{ __('messages.market.buy') }}
                                </button>
                            </div>
                        </div>

                        @include('partials.pager')
                    </template>
                </template>
            </div>
        </div>
    </div>
</market>
