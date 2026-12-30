<news url="{{ route('api_news') }}" fame-url="{{ route('api_news_fame') }}" fairness-url="{{ route('api_fairness') }}" inline-template>
    <div class="news modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.news.singular') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['news' => 'messages.news.singular', 'fame' => 'messages.news.fame', 'wanted' => 'messages.fairness.wanted'] as $tab => $title)
                            <li class="nav-item">
                                <a class="nav-link"
                                   :class="{active: isSelectedTab('{{ $tab }}')}"
                                   href="#"
                                   @click.prevent="show('{{ $tab }}')">
                                    {{ __($title) }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div v-if="isFailed" class="modal-body separator">
                    <p class="highlight-danger mb-0" role="alert">{{ __('messages.news.failed') }}</p>
                </div>

                <template v-if="isSelectedTab('news') && news">
                    <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-news') }}')">
                        <p>{{ __('messages.news.description') }}</p>
                    </div>
                    <div v-if="!news.is_enabled" class="modal-body separator">
                        <p class="highlight-warning mb-0">{{ __('messages.news.disabled') }}</p>
                    </div>
                    <div v-else-if="!news.data.length" class="modal-body separator">
                        <p class="text-center mb-0">{{ __('messages.news.empty') }}</p>
                    </div>
                    <article v-for="item in news.data" :key="item.id" class="modal-body separator tile news-article">
                        <img :src="item.image" alt="" loading="lazy">
                        <div>
                            <h5>@{{ item.title }}</h5>
                            <p>@{{ item.body }}</p>
                            <small>@{{ item.created_at | fromNow }}</small>
                            <button v-if="item.planet_id" type="button" class="btn btn-sm btn-primary d-block mt-2" @click="visitPlanet({id: item.planet_id})"><i class="fas fa-eye"></i> {{ __('messages.visit.open') }}</button>
                        </div>
                    </article>
                    @include('partials.pager')
                </template>

                <template v-if="isSelectedTab('wanted') && fairness">
                    <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-bounty') }}')">
                        <p>{{ __('messages.fairness.wanted_description') }}</p>
                    </div>
                    <div v-if="fairness.bounty" class="modal-body separator">
                        <p class="highlight-danger mb-0">
                            <i class="fas fa-crosshairs"></i>
                            {{ __('messages.fairness.wanted_self') }} (@{{ fairness.bounty | number }})
                        </p>
                    </div>
                    <div v-if="!fairness.is_bounty_enabled" class="modal-body separator">
                        <p class="highlight-warning mb-0">{{ __('messages.fairness.wanted_disabled') }}</p>
                    </div>
                    <div v-if="!fairness.wanted.length" class="modal-body separator">
                        <p class="text-center mb-0">{{ __('messages.fairness.wanted_empty') }}</p>
                    </div>
                    <article v-for="item in fairness.wanted" :key="item.username" class="modal-body separator tile news-article">
                        <img src="{{ App\Game\NewsManager::image('news-wanted') }}" alt="" loading="lazy">
                        <div>
                            <h5>
                                <a href="#" @click.prevent="openUser(item.username)"><template v-if="item.alliance">[@{{ item.alliance }}]</template> @{{ item.username }}</a>
                            </h5>
                            <p>{{ __('validation.attributes.level') }} @{{ item.level }}</p>
                            <strong class="highlight-warning">
                                <i class="fas fa-crosshairs"></i>
                                {{ __('messages.fairness.bounty') }}: @{{ item.bounty | number }} {{ __('validation.attributes.energy') }}
                            </strong>
                        </div>
                    </article>
                </template>

                <template v-if="isSelectedTab('fame') && fame">
                    <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-fame') }}')">
                        <p>{{ __('messages.news.fame_description') }}</p>
                    </div>
                    <div v-if="fame.records.length" class="modal-body separator">
                        <div class="fame-records">
                            <div v-for="record in fame.records" :key="record.type" class="fame-record">
                                <img :src="record.image" alt="" loading="lazy">
                                <small>
                                    @foreach (__('messages.news.records') as $type => $name)
                                        <template v-if="record.type === '{{ $type }}'">{{ $name }}</template>
                                    @endforeach
                                </small>
                                <a v-if="record.username" href="#" @click.prevent="openUser(record.username)">@{{ record.name }}</a>
                                <span v-else>@{{ record.name }}</span>
                                <strong class="highlight-warning">@{{ record.value | number }}</strong>
                            </div>
                        </div>
                    </div>
                    <div class="modal-body separator">
                        <h5>{{ __('messages.news.battles') }}</h5>
                        <p v-if="!fame.battles.length" class="mb-0">{{ __('messages.news.no_battles') }}</p>
                        <ol v-else class="fame-battles">
                            <li v-for="battle in fame.battles" :key="battle.id">
                                <div>
                                    <a href="#" :class="{'highlight-warning': battle.has_attacker_won}" @click.prevent="openUser(battle.attacker)">@{{ battle.attacker }}</a>
                                    {{ __('messages.news.against') }}
                                    <a href="#" :class="{'highlight-warning': !battle.has_attacker_won}" @click.prevent="openUser(battle.defender)">@{{ battle.defender }}</a>
                                    (@{{ battle.planet }})
                                </div>
                                <small>
                                    {{ __('messages.news.winner') }}: @{{ battle.has_attacker_won ? battle.attacker : battle.defender }},
                                    {{ __('messages.news.losses') }}: @{{ battle.losses | number }},
                                    {{ __('messages.news.value') }}: @{{ battle.value | number }},
                                    @{{ battle.created_at | fromNow }}
                                </small>
                            </li>
                        </ol>
                    </div>
                </template>
            </div>
        </div>
    </div>
</news>
