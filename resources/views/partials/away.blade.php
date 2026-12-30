@php
    use App\Game\NewsManager;
@endphp
<away url="{{ route('api_away') }}" return-url="{{ route('api_return') }}" inline-template>
    <div class="away modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.away.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-away') }}')">
                    <p>{{ __('messages.away.banner') }}</p>
                </div>
                <div v-if="data.gift" class="modal-body separator away-gift">
                    <img class="art" src="{{ NewsManager::image('invite-gift') }}" alt="">
                    <div>
                        <h5>{{ __('messages.return.welcome') }}</h5>
                        <span class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ data.gift.energy | number }}</span>
                        <span v-if="data.gift.solarion" class="highlight-success"><i class="fas fa-sun"></i> +@{{ data.gift.solarion | number }}</span>
                    </div>
                </div>
                <div class="modal-body separator">
                    <p>{{ __('messages.away.duration') }}: <strong>@{{ duration(data.seconds) }}</strong></p>
                    <h5>{{ __('messages.away.gains') }}</h5>
                    <div class="away-gains">
                        <span class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ data.energy | number }} <small>{{ __('messages.away.energy') }}</small></span>
                        <span v-for="resource in data.resources" :key="resource.id">
                            <span class="item item-sm" :class="resource | item('resource')"></span>
                            +@{{ resource.quantity | number }} <small>@{{ resource.name }}</small>
                        </span>
                    </div>
                </div>
                <div class="modal-body separator">
                    <h5>{{ __('messages.away.done') }}</h5>
                    <p v-if="!data.entries.length" class="mb-0">{{ __('messages.away.nothing') }}</p>
                    <ul v-else class="away-list">
                        <li v-for="entry in data.entries" :key="entry.id">
                            <i class="fas fa-fw" :class="{research: 'fa-flask highlight-success', heart: 'fa-heart highlight-danger'}[entry.type] || 'fa-hammer highlight-success'"></i>
                            <span><strong>@{{ entry.title }}</strong> @{{ entry.text }}</span>
                        </li>
                        <li v-if="data.entry_count > data.entries.length"
                            v-text="`{{ __('messages.away.more', ['count' => '${data.entry_count - data.entries.length}']) }}`"></li>
                    </ul>
                </div>
                <div v-if="data.battles.length" class="modal-body separator">
                    <h5>{{ __('messages.away.battles') }} (@{{ data.battle_count }})</h5>
                    <ul class="away-list">
                        <li v-for="battle in data.battles" :key="battle.id">
                            <i class="fas fa-fw" :class="battle.is_attack ? 'fa-shield-alt' : 'fa-crosshairs'"></i>
                            <span>
                                <span v-if="battle.is_attack" v-text="`{{ __('messages.away.attacked', ['enemy' => '${battle.enemy || \''.__('messages.away.unknown').'\'}', 'planet' => '${battle.planet}']) }}`"></span>
                                <span v-else v-text="`{{ __('messages.away.attacking', ['planet' => '${battle.planet}']) }}`"></span>:
                                <strong v-if="battle.is_won" class="highlight-success">{{ __('messages.away.won') }}</strong>
                                <strong v-else class="highlight-danger">{{ __('messages.away.lost') }}</strong>
                            </span>
                        </li>
                    </ul>
                </div>
                <div v-if="data.message_count || data.full_count || data.idle_count" class="modal-body separator">
                    <h5>{{ __('messages.away.todo') }}</h5>
                    <ul class="away-list">
                        <li v-if="data.message_count">
                            <i class="fas fa-fw fa-envelope"></i>
                            <span>{{ __('messages.away.messages') }}: <strong>@{{ data.message_count }}</strong></span>
                            <button type="button" class="btn btn-sm btn-primary ml-auto" @click="openMailbox()">{{ __('messages.away.read') }}</button>
                        </li>
                        <li v-if="data.full_count">
                            <i class="fas fa-fw fa-box highlight-warning"></i>
                            <span>{{ __('messages.away.full') }}: <strong>@{{ data.full_count }}</strong></span>
                        </li>
                        <li v-if="data.idle_count">
                            <i class="fas fa-fw fa-hammer"></i>
                            <span>{{ __('messages.away.idle') }}: <strong>@{{ data.idle_count }}</strong></span>
                        </li>
                    </ul>
                </div>
                <div v-if="data.can_ask" class="modal-body separator away-gift">
                    <img class="art" src="{{ NewsManager::image('push-message') }}" alt="">
                    <div>
                        <h5>{{ __('messages.return.ask') }}</h5>
                        <p class="mb-2">{{ __('messages.return.ask_text') }}</p>
                        <button type="button" class="btn btn-sm btn-primary" @click="answer(true)">{{ __('messages.return.yes') }}</button>
                        <button type="button" class="btn btn-sm btn-secondary" @click="answer(false)">{{ __('messages.return.no') }}</button>
                    </div>
                </div>
                <p v-if="isThanked" class="modal-body separator highlight-success mb-0">{{ __('messages.return.thanks') }}</p>
                <div class="modal-body text-center">
                    <button type="button" class="btn btn-success" data-dismiss="modal">{{ __('messages.away.go') }}</button>
                </div>
            </div>
        </div>
    </div>
</away>
