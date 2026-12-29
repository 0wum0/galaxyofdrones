@php
    use App\Game\NewsManager;
    $energy = '<i class="fas fa-bolt"></i>';
@endphp
<template v-if="alliance && isSelectedTab('aid') && aid">
    <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-aid') }}')">
        <p>{{ __('messages.aid.banner') }}</p>
    </div>
    <div class="modal-body alliance-board">
        <h5><i class="fas fa-thumbtack"></i> {{ __('messages.aid.notice') }}
            <button v-if="isOfficer && noticeText === null" type="button" class="btn btn-sm btn-outline-primary" @click="noticeText = aid.notice || ''">{{ __('messages.aid.notice_edit') }}</button>
        </h5>
        <p v-if="noticeText === null" class="message-text mb-0">@{{ aid.notice || translations.noticeEmpty }}</p>
        <form v-else @submit.prevent="saveNotice()">
            <textarea class="form-control" rows="3" maxlength="500" aria-label="{{ __('messages.aid.notice') }}" v-model="noticeText"></textarea>
            <button class="btn btn-sm btn-success mt-2" :disabled="isSubmitted">{{ __('messages.save') }}</button>
            <button type="button" class="btn btn-sm btn-link mt-2" @click="noticeText = null">{{ __('messages.cancel') }}</button>
        </form>
    </div>
    <div v-if="!aid.is_enabled" class="modal-body separator">
        <p class="mb-0">{{ __('messages.aid.error.disabled') }}</p>
    </div>
    <template v-else>
        <div class="modal-body separator">
            <p v-if="success" class="highlight-success" role="status">@{{ success }}</p>
            <p v-if="aid.wait" class="highlight-warning mb-0"><i class="far fa-clock"></i> {{ __('messages.aid.wait') }} @{{ aid.wait | timer }}</p>
            <div class="alliance-cards">
                <form v-if="!aid.wait" class="alliance-card" @submit.prevent="sendEnergy()">
                    <h5>{!! $energy !!} {{ __('messages.aid.send') }}</h5>
                    <p>{{ __('messages.aid.send_help') }}</p>
                    <select class="form-control" required aria-label="{{ __('messages.aid.member') }}" v-model="gift.username">
                        <option value="" disabled>{{ __('messages.aid.choose') }}</option>
                        <option v-for="member in receivers" :key="member.username" :value="member.username" :disabled="member.is_new">
                            @{{ member.username }} (<template v-if="member.is_new">{{ __('messages.aid.new_member') }}</template><template v-else>{{ __('messages.aid.can_receive') }}: @{{ member.left | number(0) }}</template>)
                        </option>
                    </select>
                    <div class="input-group">
                        <input v-model.number="gift.energy" class="form-control" type="number" min="1" :max="maxGift" required aria-label="{{ __('validation.attributes.energy') }}">
                        <div class="input-group-append">
                            <button type="button" class="btn btn-primary" @click="gift.energy = maxGift">{{ __('messages.megastructure.max') }}</button>
                            <button class="btn btn-success" :disabled="isSubmitted || !gift.username || !gift.energy">{{ __('messages.aid.give') }}</button>
                        </div>
                    </div>
                    <small>{{ __('messages.aid.you_can_receive') }}: @{{ aid.left | number(0) }} / @{{ aid.limit | number(0) }}</small>
                </form>
                <div class="alliance-card">
                    <h5><i class="fas fa-piggy-bank"></i> {{ __('messages.aid.bank') }}: @{{ aid.bank | number(0) }}</h5>
                    <p>{{ __('messages.aid.bank_help') }}</p>
                    <form class="input-group" @submit.prevent="deposit()">
                        <input v-model.number="depositEnergy" class="form-control" type="number" min="1" :max="aid.energy" required aria-label="{{ __('validation.attributes.energy') }}" placeholder="{{ __('validation.attributes.energy') }}">
                        <div class="input-group-append"><button class="btn btn-success" :disabled="isSubmitted || !depositEnergy">{{ __('messages.aid.deposit') }}</button></div>
                    </form>
                    <form v-if="isOfficer" @submit.prevent="payout()">
                        <select class="form-control" required aria-label="{{ __('messages.aid.payout') }}" v-model="payoutTarget">
                            <option value="" disabled>{{ __('messages.aid.payout') }}: {{ __('messages.aid.choose') }}</option>
                            <optgroup label="{{ __('messages.aid.to_member') }}">
                                <option v-for="member in aid.members" :key="member.username" :value="`user:${member.username}`" :disabled="member.is_new">@{{ member.username }} (@{{ member.left | number(0) }})</option>
                            </optgroup>
                            <optgroup label="{{ __('messages.aid.to_works') }}">
                                @foreach (App\Game\MegastructureManager::TYPES as $type => $value)
                                    <option value="works:{{ $type }}">{{ __("messages.megastructure.types.{$type}.name") }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                        <div class="input-group">
                            <input v-model.number="payoutEnergy" class="form-control" type="number" min="1" :max="aid.bank" required aria-label="{{ __('validation.attributes.energy') }}" placeholder="{{ __('validation.attributes.energy') }}">
                            <div class="input-group-append"><button class="btn btn-primary" :disabled="isSubmitted || !payoutTarget || !payoutEnergy">{{ __('messages.aid.payout') }}</button></div>
                        </div>
                    </form>
                </div>
                <div class="alliance-card" :class="{'is-alert': aid.alert.remaining}">
                    <h5><i class="fas fa-bullhorn"></i> {{ __('messages.aid.alert') }}</h5>
                    <p>{{ __('messages.aid.alert_help', ['hours' => config('game.alliance.alert_hours'), 'bonus' => config('game.alliance.alert_bonus')]) }}</p>
                    <p v-if="aid.alert.remaining" class="highlight-danger mb-0"><i class="far fa-clock"></i> {{ __('messages.aid.alert_active') }} @{{ aid.alert.remaining | timer }}</p>
                    <button v-else-if="isOfficer" type="button" class="btn btn-danger btn-block" :disabled="isSubmitted || aid.bank < aid.alert.cost" @click="help('post', 'alert')">
                        {{ __('messages.aid.alert_start') }} ({!! $energy !!} @{{ aid.alert.cost | number(0) }})
                    </button>
                </div>
                <form v-if="isOfficer" class="alliance-card" @submit.prevent="sendCircular()">
                    <h5><i class="fas fa-envelope-open-text"></i> {{ __('messages.aid.circular') }}</h5>
                    <p>{{ __('messages.aid.circular_help') }}</p>
                    <textarea class="form-control" rows="2" maxlength="1500" required aria-label="{{ __('messages.aid.circular') }}" v-model="circular"></textarea>
                    <button class="btn btn-primary btn-block" :disabled="isSubmitted || !circular.trim()">{{ __('messages.message.send') }}</button>
                </form>
            </div>
        </div>
        <div class="modal-body separator">
            <h5>{{ __('messages.aid.wishes') }}</h5>
            <p v-if="!aid.wishes.length">{{ __('messages.aid.no_wishes') }}</p>
            <div v-for="wish in aid.wishes" :key="wish.id" class="alliance-row">
                <img class="art" :src="wish.avatar" alt="">
                <div class="alliance-text">
                    <strong>@{{ wish.username }}</strong>
                    <small>{!! $energy !!} @{{ wish.received | number(0) }} / @{{ wish.energy | number(0) }}</small>
                    <div class="progress"><div class="progress-bar bg-warning" :style="{width: `${wish.received / wish.energy * 100}%`}"></div></div>
                    <small v-if="wish.text">@{{ wish.text }}</small>
                </div>
                <button v-if="wish.is_own" type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="help('delete', 'wish')">{{ __('messages.aid.wish_remove') }}</button>
                <button v-else-if="!aid.wait" type="button" class="btn btn-sm btn-success" @click="answerWish(wish)">{{ __('messages.aid.give') }}</button>
            </div>
            <form v-if="!aid.wait && !hasWish" class="alliance-wish" @submit.prevent="makeWish()">
                <input v-model.number="wish.energy" class="form-control" type="number" min="1" :max="aid.limit" required aria-label="{{ __('validation.attributes.energy') }}" placeholder="{{ __('validation.attributes.energy') }}">
                <input v-model="wish.text" class="form-control" maxlength="200" aria-label="{{ __('messages.aid.wish_text') }}" placeholder="{{ __('messages.aid.wish_text') }}">
                <button class="btn btn-primary" :disabled="isSubmitted || !wish.energy">{{ __('messages.aid.wish') }}</button>
            </form>
        </div>
        <div class="modal-body separator">
            <h5>{{ __('messages.aid.ranking') }}</h5>
            <div v-for="(member, index) in aid.members" :key="member.username" class="alliance-row" :class="{'highlight-success': member.is_own}">
                <span class="alliance-rank">@{{ index + 1 }}</span>
                <img class="art" :src="member.avatar" alt="">
                <div class="alliance-text">
                    <strong>@{{ member.username }}</strong>
                    <small>{!! $energy !!} @{{ member.given | number(0) }} {{ __('messages.aid.given') }} · @{{ member.received | number(0) }} {{ __('messages.aid.received') }}</small>
                </div>
            </div>
        </div>
        <div class="modal-body separator">
            <h5>{{ __('messages.aid.history') }}</h5>
            <p v-if="!aid.transfers.length" class="mb-0">{{ __('messages.aid.no_history') }}</p>
            <p v-for="item in aid.transfers" :key="item.id" class="alliance-log">
                <strong>@{{ item.sender || '–' }}</strong><template v-if="item.recipient"> <i class="fas fa-arrow-right"></i> <strong>@{{ item.recipient }}</strong></template>:
                @foreach (trans('messages.aid.kinds') as $kind => $text)
                    <template v-if="item.kind === '{{ $kind }}'">{{ $text }}</template>
                @endforeach
                <template v-if="item.value">({!! $energy !!} @{{ item.value | number(0) }})</template>
                <small>@{{ item.created_at | fromNow }}</small>
            </p>
        </div>
    </template>
</template>
