@php
    use App\Game\NewsManager;

    $translations = Illuminate\Support\Arr::only(__('messages.espionage'), ['failed', 'confirm', 'dismantle', 'cancel', 'found', 'nothing']);
    $url = fn ($name) => str_replace('/0', '/__post__', route("api_espionage_{$name}", 0));
@endphp
<espionage url="{{ route('api_espionage') }}"
           sweep-url="{{ route('api_espionage_sweep') }}"
           check-url="{{ $url('check') }}"
           destroy-url="{{ $url('destroy') }}"
           respond-url="{{ $url('respond') }}"
           :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="espionage-modal modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.espionage.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['posts', 'defense'] as $tab)
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="select('{{ $tab }}')">
                                    {{ __("messages.espionage.{$tab}") }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-espionage') }}')">
                    <p v-if="isSelectedTab('posts')">{{ __('messages.espionage.banner') }}</p>
                    <p v-else>{{ __('messages.espionage.banner_defense') }}</p>
                </div>
                <div v-if="!data.is_enabled || notice || error" class="modal-body">
                    <p v-if="!data.is_enabled" class="mb-0 highlight-warning">{{ __('messages.espionage.error.disabled') }}</p>
                    <p v-if="notice" class="mb-0 highlight-success" role="status">@{{ notice }}</p>
                    <p v-if="error" class="mb-0 highlight-danger" role="alert">@{{ error }}</p>
                </div>
                <template v-if="isSelectedTab('posts')">
                    <div class="modal-body">
                        <p>{{ __('messages.espionage.help') }}</p>
                        <p class="mb-0">{{ __('messages.espionage.posts') }}: <strong>@{{ data.posts.length }} / @{{ data.max_count }}</strong></p>
                    </div>
                    <div v-if="!data.posts.length" class="modal-body separator">
                        <div class="fairness-notice mb-0">
                            <img class="art" src="{{ NewsManager::image('spy-post') }}" alt="">
                            <p>{{ __('messages.espionage.empty') }}</p>
                        </div>
                    </div>
                    <div v-for="post in data.posts" :key="post.id" class="modal-body separator tile">
                        <button type="button" class="discovery-item" :aria-expanded="postId === post.id ? 'true' : 'false'" @click="toggle(post)">
                            <img class="art" src="{{ NewsManager::image('spy-post') }}" alt="">
                            <span>
                                <strong>@{{ post.planet.name }}</strong>
                                <small>@{{ post.username }}</small>
                                <small>{{ __('messages.espionage.next') }} @{{ post.report_at | fromNow }} · {{ __('messages.espionage.ends') }} @{{ post.expires_at | fromNow }}</small>
                            </span>
                            <i class="fas" :class="postId === post.id ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                        </button>
                        <template v-if="postId === post.id">
                            <p v-if="!post.reports.length" class="mt-3">{{ __('messages.espionage.waiting') }}</p>
                            <div v-for="report in post.reports" :key="report.id" class="spy-report">
                                <h6>
                                    <i class="far fa-clock"></i> @{{ report.created_at | fromNow }}
                                    <span v-if="report.verdict === 'real'" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.espionage.verdict.real') }}</span>
                                    <span v-if="report.verdict === 'fake'" class="highlight-danger"><i class="fas fa-exclamation-triangle"></i> {{ __('messages.espionage.verdict.fake') }}</span>
                                    <span v-if="report.verdict === 'unclear'" class="highlight-warning"><i class="fas fa-question"></i> {{ __('messages.espionage.verdict.unclear') }}</span>
                                </h6>
                                <p class="mb-1">{{ __('messages.espionage.strength') }}: <strong>@{{ report.defense | number }}</strong></p>
                                @foreach (['resources' => 'resource', 'units' => 'unit'] as $key => $type)
                                    <div v-if="report.{{ $key }}.length" class="spy-items">
                                        <span v-for="item in report.{{ $key }}" :key="item.id">
                                            <span class="item item-sm" :class="item | item('{{ $type }}')" :title="item.name"></span>
                                            <small>@{{ item.name }}<br><strong>@{{ item.quantity | number }}</strong></small>
                                        </span>
                                    </div>
                                @endforeach
                                <p v-if="!report.resources.length && !report.units.length" class="mb-1">{{ __('messages.espionage.nobody') }}</p>
                                <p v-for="(fleet, index) in report.fleets" :key="index" class="mb-1">
                                    <i class="fas fa-rocket"></i>
                                    @foreach (['attack', 'occupy', 'support', 'transport'] as $type)
                                        <template v-if="fleet.type === '{{ $type }}'">{{ __("messages.movement.{$type}") }}</template>
                                    @endforeach
                                    → @{{ fleet.planet }}: @{{ fleet.quantity | number }} {{ __('messages.unit.plural') }}, {{ __('messages.espionage.arrival') }} @{{ fleet.ended_at | fromNow }}
                                </p>
                                <button v-if="report.can_check" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted || data.energy < data.check_cost" @click="check(post)">
                                    <i class="fas fa-search"></i> {{ __('messages.espionage.check') }} (<i class="fas fa-bolt"></i> @{{ data.check_cost | number }})
                                </button>
                            </div>
                            <div class="spy-actions">
                                <button type="button" class="btn btn-sm btn-primary" @click="show(post.planet)">{{ __('messages.enemy.show') }}</button>
                                <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="dismantle(post)">{{ __('messages.espionage.dismantle') }}</button>
                            </div>
                        </template>
                    </div>
                </template>
                <template v-else>
                    <div class="modal-body">
                        <p>{{ __('messages.espionage.help_defense') }}</p>
                        <button type="button" class="btn btn-success" :disabled="isSubmitted || remaining > 0 || !data.is_enabled || data.energy < data.sweep_cost" @click="sweep()">
                            <i class="fas fa-search"></i> {{ __('messages.espionage.sweep') }}
                            <template v-if="remaining">(@{{ remaining | timer }})</template>
                            <template v-else>(<i class="fas fa-bolt"></i> @{{ data.sweep_cost | number }})</template>
                        </button>
                    </div>
                    <div v-if="!data.found.length" class="modal-body separator">
                        <p class="mb-0">{{ __('messages.espionage.none') }}</p>
                    </div>
                    <div v-for="post in data.found" :key="post.id" class="modal-body separator tile">
                        <div class="task-item">
                            <img v-if="post.mode" class="art" src="{{ NewsManager::image('spy-fake') }}" alt="">
                            <img v-else class="art" src="{{ NewsManager::image('spy-post') }}" alt="">
                            <div class="task-text">
                                <strong>@{{ post.planet.name }}</strong>
                                <small>{{ __('messages.espionage.owner') }}: @{{ post.username }} · {{ __('messages.espionage.ends') }} @{{ post.expires_at | fromNow }}</small>
                                <p class="mb-0">
                                    <span v-if="post.mode === 'weak'" class="highlight-success">{{ __('messages.espionage.mode.weak') }}</span>
                                    <span v-else-if="post.mode === 'strong'" class="highlight-success">{{ __('messages.espionage.mode.strong') }}</span>
                                    <span v-else class="highlight-warning">{{ __('messages.espionage.mode.silent') }}</span>
                                </p>
                            </div>
                        </div>
                        <div class="spy-actions">
                            @foreach (['weak' => 'fa-arrow-down', 'strong' => 'fa-arrow-up'] as $mode => $icon)
                                <button type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted || post.mode === '{{ $mode }}'" @click="respond(post, '{{ $mode }}')">
                                    <i class="fas {{ $icon }}"></i> {{ __("messages.espionage.action.{$mode}") }}
                                </button>
                            @endforeach
                            <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="respond(post, 'destroy')">
                                <i class="fas fa-bomb"></i> {{ __('messages.espionage.action.destroy') }}
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</espionage>
