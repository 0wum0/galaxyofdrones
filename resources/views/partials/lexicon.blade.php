@php
    use App\Game\NewsManager;

    $tabs = ['units' => 'messages.lexicon.units', 'buildings' => 'messages.lexicon.buildings', 'resources' => 'messages.resource.plural', 'battle' => 'messages.lexicon.battle'];
    $steps = ['scout' => 'log-scout', 'compare' => 'technology-weapon', 'losses' => 'log-defeat', 'loot' => 'fleet-raid', 'heavy' => 'module-breaker', 'defend' => 'log-defense'];
@endphp
<lexicon url="{{ route('api_lexicon') }}" inline-template>
    <div class="lexicon modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.lexicon.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-lexicon') }}')">
                    <p>{{ __('messages.lexicon.banner') }}</p>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach ($tabs as $tab => $title)
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                    {{ __($title) }}
                                </a>
                            </li>
                        @endforeach
                        <li class="nav-item">
                            <a class="nav-link" href="#" @click.prevent="openFaq()">
                                <i class="fas fa-question-circle"></i> {{ __('faq.title') }}
                            </a>
                        </li>
                    </ul>
                </div>
                <template v-if="isSelectedTab('battle')">
                    @foreach ($steps as $step => $image)
                        <div class="modal-body separator">
                            <div class="fairness-notice mb-0">
                                <img class="art" src="{{ NewsManager::image($image) }}" alt="">
                                <div>
                                    <strong>{{ __("messages.lexicon.battle_{$step}") }}</strong>
                                    <p>{{ __("messages.lexicon.battle_{$step}_text") }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </template>
                <template v-else-if="item">
                    <div ref="detail" class="modal-body separator lexicon-detail">
                        <span class="item" :class="item | item(type)"></span>
                        <div>
                            <h5>@{{ item.name }}</h5>
                            <p>@{{ item.description }}</p>
                            <p class="lexicon-role">@{{ item.role }}</p>
                            <p v-if="item.ability" class="highlight-success">
                                <i class="fas fa-star"></i>
                                @{{ item.ability }}
                            </p>
                            <p v-if="item.is_known === false" class="highlight-warning">
                                <i class="fas fa-lock"></i>
                                {{ __('messages.lexicon.unknown') }}
                                (<i class="fas fa-bolt"></i> @{{ item.research_cost | number }})
                            </p>
                            <p v-if="item.parent">
                                {{ __('messages.lexicon.parent') }}: @{{ item.parent }}
                            </p>
                            <p v-if="item.limit">
                                {{ __('messages.lexicon.limit') }}: @{{ item.limit }}
                            </p>
                            <dl class="forecast-values">
                                <div v-for="value in item.values" :key="value.name">
                                    <dt>@{{ value.name }}</dt>
                                    <dd>
                                        @{{ value.value | number }}
                                        <template v-if="value.end_value !== undefined && value.end_value !== value.value">→ @{{ value.end_value | number }}</template>
                                    </dd>
                                </div>
                                <div v-for="value in item.bonuses" :key="value.name">
                                    <dt>@{{ value.name }}</dt>
                                    <dd>
                                        @{{ value.value | percent }}
                                        <template v-if="value.end_value !== value.value">→ @{{ value.end_value | percent }}</template>
                                    </dd>
                                </div>
                                <div v-if="item.efficiency">
                                    <dt>{{ __('messages.lexicon.efficiency') }}</dt>
                                    <dd>@{{ item.efficiency }}</dd>
                                </div>
                                <div v-if="item.cost">
                                    <dt>{{ __('messages.lexicon.cost') }}</dt>
                                    <dd><i class="fas fa-bolt"></i> @{{ item.cost | number }}</dd>
                                </div>
                                <div v-if="item.time">
                                    <dt>{{ __('messages.lexicon.time') }}</dt>
                                    <dd>@{{ item.time | timer }}</dd>
                                </div>
                            </dl>
                            <small v-if="type === 'building'">{{ __('messages.lexicon.levels') }} @{{ item.end_level }}.</small>
                            <template v-if="item.is_fighter">
                                @foreach (['beats' => 'success', 'loses' => 'danger'] as $list => $color)
                                    <h6 class="highlight-{{ $color }} mt-3">{{ __("messages.lexicon.{$list}") }}</h6>
                                    <p v-if="!item.{{ $list }}.length">{{ __("messages.lexicon.{$list}_none") }}</p>
                                    <div v-else class="forecast-units">
                                        <a v-for="unit in item.{{ $list }}" :key="unit.id" href="#" @click.prevent="show(unit.id)">
                                            <span class="item item-sm" :class="unit | item('unit')"></span>
                                            <span>@{{ unit.name }}</span>
                                        </a>
                                    </div>
                                @endforeach
                                <small>{{ __('messages.lexicon.compare_help') }}</small>
                            </template>
                        </div>
                    </div>
                    <div class="modal-body separator lexicon-list">
                        <button v-for="entry in items"
                                :key="entry.id"
                                type="button"
                                class="workshop-unit"
                                :class="{active: entry === item}"
                                :aria-pressed="entry === item ? 'true' : 'false'"
                                @click="show(entry.id)">
                            <span class="item item-sm" :class="entry | item(type)"></span>
                            <strong>@{{ entry.name }}</strong>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</lexicon>
