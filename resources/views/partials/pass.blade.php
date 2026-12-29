@php
    use App\Game\NewsManager;

    $translations = [
        'failed' => __('messages.pass.failed'),
        'confirm' => __('messages.pass.confirm', ['count' => '__count__']),
        'yes' => __('messages.skin.buy'),
        'cancel' => __('messages.cancel'),
    ];
@endphp
<pass url="{{ route('api_pass') }}"
      :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="pass modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.pass.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div v-if="isFailed && !data" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.pass.failed') }}</p></div>
                <div v-if="data && !data.pass" class="modal-body"><p class="text-center mb-0">{{ __('messages.pass.empty') }}</p></div>
                <template v-if="data && data.pass">
                    <div class="pass-hero" :style="{backgroundImage: `url('${data.pass.image}')`}">
                        <div>
                            <h4>@{{ data.pass.name }}</h4>
                            <p>@{{ data.pass.text }}</p>
                            <p class="pass-time"><i class="fas fa-hourglass-half"></i> {{ __('messages.tournament.ends') }} @{{ data.pass.ended_at | fromNow }}</p>
                        </div>
                    </div>
                    <div class="modal-body pass-status">
                        <div class="pass-level">
                            <small>{{ __('messages.pass.stage') }}</small>
                            <strong>@{{ data.stage }}</strong>
                        </div>
                        <div class="pass-bar">
                            <div class="progress"><div class="progress-bar" :style="{width: `${progress}%`}"></div></div>
                            <small>
                                <template v-if="data.stage < data.stages.length">@{{ data.points % data.pass.stage_points }} / @{{ data.pass.stage_points }} {{ __('messages.tournament.points') }}</template>
                                <template v-else>{{ __('messages.pass.done') }}</template>
                                <span>{{ __('messages.pass.today') }}: @{{ data.day_points }} / @{{ data.max_day_points }}</span>
                            </small>
                        </div>
                        <button v-if="data.claimable_count" type="button" class="btn btn-success" :disabled="isSubmitted" @click="claim()">
                            <i class="fas fa-gift"></i> {{ __('messages.pass.claim') }} (@{{ data.claimable_count }})
                        </button>
                        <button v-else-if="data.day_points < data.max_day_points" type="button" class="btn btn-primary" @click="openTasks()">
                            <i class="fas fa-tasks"></i> {{ __('messages.pass.tasks') }}
                        </button>
                    </div>
                    <p v-if="error" class="modal-body highlight-danger mb-0 py-1" role="alert">@{{ error }}</p>
                    <div ref="track" class="pass-track">
                        <div class="pass-names">
                            <span>{{ __('messages.pass.free') }}</span>
                            <span class="is-gold"><i class="fas fa-crown"></i> {{ __('messages.pass.gold') }}</span>
                        </div>
                        <div v-for="item in data.stages" :key="item.stage" class="pass-stage" :class="{'is-reached': item.is_reached, 'is-next': item.stage === Math.min(data.stage + 1, data.stages.length)}">
                            @foreach (['free', 'premium'] as $row)
                                <button v-if="item.{{ $row }}"
                                        type="button"
                                        class="pass-item is-{{ $row }}"
                                        :class="{active: isSelected(item.stage, '{{ $row }}'), claimable: item.{{ $row }}.is_claimable, claimed: item.{{ $row }}.is_claimed}"
                                        :title="item.{{ $row }}.name"
                                        @click="select(item.stage, '{{ $row }}')">
                                    @include('partials.skin-preview', ['skin' => "item.{$row}"])
                                    <i v-if="item.{{ $row }}.is_claimed" class="pass-mark fas fa-check"></i>
                                    <i v-else-if="item.{{ $row }}.is_claimable" class="pass-mark fas fa-gift"></i>
                                    <i v-else-if="item.{{ $row }}.is_locked" class="pass-mark fas fa-lock"></i>
                                </button>
                                <span v-else class="pass-item is-empty"></span>
                                @if ($row === 'free')
                                    <span class="pass-number"><b>@{{ item.stage }}</b></span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <div class="modal-body separator pass-detail">
                        <div class="pass-look">@include('partials.skin-preview', ['skin' => 'shown'])</div>
                        <div>
                            <h4>@{{ shown.name }}</h4>
                            @foreach (App\Game\SkinManager::SKINS as $slot => $skins)
                                <p v-if="shown.slot === '{{ $slot }}'">{{ __("messages.skin.help.{$slot}") }}</p>
                            @endforeach
                            <button v-if="shown.is_claimed" type="button" class="btn btn-sm btn-success" @click="openSkins()"><i class="fas fa-paint-roller"></i> {{ __('messages.skin.wear') }}</button>
                            <template v-else-if="!data.is_premium">
                                <button v-if="data.solarion >= data.pass.price" type="button" class="btn btn-warning" :disabled="isSubmitted" @click="buy()">
                                    <i class="fas fa-crown"></i> {{ __('messages.pass.buy') }}: @{{ data.pass.price }} {{ __('messages.solarion.name') }}
                                </button>
                                <button v-else type="button" class="btn btn-warning" @click="openShop()">
                                    <i class="fas fa-crown"></i> {{ __('messages.pass.gold') }}: @{{ data.pass.price }} {{ __('messages.solarion.name') }}
                                </button>
                                <small class="d-block mt-1">{{ __('messages.skin.have') }}: @{{ data.solarion | number(0) }} {{ __('messages.solarion.name') }}. {{ __('messages.pass.buy_help') }}</small>
                            </template>
                        </div>
                    </div>
                    <div class="modal-body separator"><p class="pass-help"><i class="fas fa-info-circle"></i> {{ __('messages.pass.help') }}</p></div>
                </template>
            </div>
        </div>
    </div>
</pass>
