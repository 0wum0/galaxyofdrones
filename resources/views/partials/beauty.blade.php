@php
    use App\Game\NewsManager;
@endphp
<beauty url="{{ route('api_beauty') }}" inline-template>
    <div class="beauty modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.beauty.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="tournament-hero" style="background-image: url('{{ NewsManager::image('banner-beauty') }}')">
                    <div>
                        <h4>{{ __('messages.beauty.banner') }}</h4>
                        <p>{{ __('messages.beauty.intro') }}</p>
                        <p v-if="data" class="tournament-time"><i class="fas fa-hourglass-half"></i> {{ __('messages.beauty.ends') }} @{{ data.ended_at | fromNow }}</p>
                    </div>
                </div>
                <div v-if="isFailed" class="modal-body">
                    <p class="highlight-danger mb-0" role="alert">{{ __('messages.beauty.failed') }}</p>
                </div>
                <template v-if="data">
                    <div class="modal-body tournament-tabs">
                        <div class="beauty-prizes">
                            <div>
                                <small>{{ __('messages.beauty.left') }}</small>
                                <strong class="beauty-hearts"><i v-for="n in Math.min(10, data.limit)" :key="n" class="fa-heart" :class="n <= data.left ? 'fas' : 'far'"></i></strong>
                            </div>
                            <div v-for="prize in data.prizes" :key="prize.place">
                                @foreach (range(1, 3) as $place)
                                    <img v-if="prize.place === {{ $place }}" src="{{ NewsManager::image("cup-{$place}") }}" alt="">
                                @endforeach
                                <span>@{{ prize.solarion | number }} <i class="fas fa-coins highlight-warning" title="Solarion"></i></span>
                            </div>
                        </div>
                        <ul class="nav nav-tabs nav-fill">
                            @foreach (['now' => 'fa-heart', 'discover' => 'fa-compass', 'history' => 'fa-trophy'] as $tab => $icon)
                                <li class="nav-item">
                                    <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                        <i class="fas {{ $icon }}"></i> {{ __("messages.beauty.{$tab}") }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div v-if="isSelectedTab('now')" class="modal-body">
                        <p v-if="!data.planets.length" class="text-center">{{ __('messages.beauty.empty') }}</p>
                        <div class="beauty-grid">
                            @include('partials.beauty-card', ['list' => 'data.planets'])
                        </div>
                        <section class="beauty-own">
                            <h6><i class="fas fa-heart highlight-danger"></i> {{ __('messages.beauty.own') }}</h6>
                            <p v-if="!data.own.planets.length" class="mb-0">{{ __('messages.beauty.own_empty') }}</p>
                            <p v-for="planet in data.own.planets" :key="planet.id"><span>@{{ planet.name }}</span> <strong>@{{ planet.hearts | number }} <i class="fas fa-heart highlight-danger"></i></strong></p>
                            <p v-if="data.own.place"><span>{{ __('messages.rank.place') }}</span> <strong>@{{ data.own.place }}</strong></p>
                        </section>
                    </div>

                    <div v-if="isSelectedTab('discover')" class="modal-body">
                        <p class="text-center">
                            <template v-if="data.discover.length">{{ __('messages.beauty.discover_help') }}</template>
                            <template v-else>{{ __('messages.beauty.discover_empty') }}</template>
                        </p>
                        <div class="beauty-grid">
                            @include('partials.beauty-card', ['list' => 'data.discover'])
                        </div>
                    </div>

                    <div v-if="isSelectedTab('history')" class="modal-body">
                        <p v-if="!data.history.length" class="text-center mb-0">{{ __('messages.beauty.history_empty') }}</p>
                        <section v-for="week in data.history" :key="week.day" class="tournament-past">
                            <h5><img src="{{ NewsManager::image('beauty') }}" alt=""> @{{ week.day }}</h5>
                            <div>
                                <button v-for="planet in week.planets" :key="planet.place" type="button" @click="planet.can_visit ? visitPlanet(planet) : openUser(planet.username)">
                                    @foreach (range(1, 3) as $place)
                                        <img v-if="planet.place === {{ $place }}" src="{{ NewsManager::image("cup-{$place}") }}" alt="">
                                    @endforeach
                                    <span>
                                        <strong>@{{ planet.name }}</strong>
                                        <small>@{{ planet.username }} · @{{ planet.hearts | number }} <i class="fas fa-heart highlight-danger"></i></small>
                                    </span>
                                </button>
                            </div>
                        </section>
                    </div>
                </template>
            </div>
        </div>
    </div>
</beauty>
