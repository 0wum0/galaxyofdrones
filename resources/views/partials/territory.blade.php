@php
    use App\Game\NewsManager;
@endphp
<territory url="{{ route('api_territory') }}" inline-template>
    <div class="territory modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.territory.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-territory') }}')">
                    <p>{{ __('messages.territory.banner') }}</p>
                </div>
                <div v-if="isFailed" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.territory.failed') }}</p></div>
                <template v-if="data">
                    <div v-if="square" class="modal-body territory-square">
                        <div class="territory-head">
                            <h4><i class="fas fa-vector-square"></i> {{ __('messages.territory.singular') }} @{{ square.name }}</h4>
                            <button type="button" class="btn btn-sm btn-primary" @click="moveTo()"><i class="fas fa-map-marker-alt"></i> {{ __('messages.territory.show') }}</button>
                        </div>
                        <p v-if="!square.points.length" class="mb-0">{{ __('messages.territory.nobody') }}</p>
                        <div v-for="item in square.points" :key="item.id" class="territory-row" :style="{'--color': item.color}">
                            <img :src="item.logo" alt="">
                            <span>
                                <strong>[@{{ item.tag }}] @{{ item.name }}</strong>
                                <i v-if="item.id === square.owner_id" class="fas fa-crown highlight-warning" title="{{ __('messages.territory.owner') }}"></i>
                                <span class="territory-bar"><i :style="{width: `${item.points / best * 100}%`}"></i></span>
                            </span>
                            <b>@{{ item.points | number }}</b>
                        </div>
                    </div>
                    <div class="modal-body separator pb-0">
                        <ul class="nav nav-tabs nav-fill">
                            @foreach (['own' => 'fa-flag', 'ranking' => 'fa-trophy', 'help' => 'fa-question-circle'] as $tab => $icon)
                                <li class="nav-item" @if ($tab === 'own') v-if="data.alliance_id" @endif>
                                    <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                        <i class="fas {{ $icon }}"></i> {{ __("messages.territory.tabs.{$tab}") }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="modal-body">
                        <template v-if="isSelectedTab('own')">
                            <p v-if="!own.length" class="mb-0">{{ __('messages.territory.empty') }}</p>
                            <div v-else class="territory-list" :style="{'--color': alliance(data.alliance_id).color}">
                                <button v-for="item in own" :key="item.name" type="button" :class="{active: square && square.name === item.name}" @click="show(item)">
                                    <strong>@{{ item.name }}</strong> <small>@{{ item.points | number }} {{ __('messages.territory.points') }}</small>
                                </button>
                            </div>
                            <div v-if="data.can_choose" class="territory-colors">
                                <span>{{ __('messages.territory.color') }}</span>
                                <button v-for="(color, index) in data.colors"
                                        :key="color"
                                        type="button"
                                        :class="{active: alliance(data.alliance_id).color === color}"
                                        :style="{backgroundColor: color}"
                                        :aria-label="`{{ __('messages.territory.color') }} ${index + 1}`"
                                        :disabled="isSubmitted"
                                        @click="choose(index)"></button>
                            </div>
                        </template>
                        <template v-else-if="isSelectedTab('ranking')">
                            <p v-if="!data.ranking.length" class="mb-0">{{ __('messages.territory.free') }}</p>
                            <div v-for="(item, index) in data.ranking" :key="item.alliance_id" class="territory-row" :style="{'--color': alliance(item.alliance_id).color}">
                                <strong class="territory-place">@{{ index + 1 }}</strong>
                                <img :src="alliance(item.alliance_id).logo" alt="">
                                <span>
                                    <strong>[@{{ alliance(item.alliance_id).tag }}] @{{ alliance(item.alliance_id).name }}</strong>
                                    <span class="territory-bar"><i :style="{width: `${item.count / data.ranking[0].count * 100}%`}"></i></span>
                                </span>
                                <b>@{{ item.count | number }}</b>
                            </div>
                        </template>
                        <div v-else class="territory-help">
                            <img src="{{ NewsManager::image('territory') }}" alt="">
                            <ul>
                                @foreach (['points', 'bonus', 'draw', 'map'] as $key)
                                    <li>{{ __("messages.territory.help.{$key}", ['minimum' => config('game.territory.minimum'), 'bonus' => config('game.territory.bonus')]) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</territory>
