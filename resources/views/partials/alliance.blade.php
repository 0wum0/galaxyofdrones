@php
    $id = fn ($name) => str_replace('/0', '/__id__', route($name, 0));
    $urls = [
        'list' => route('api_alliance'),
        'own' => route('api_alliance_own'),
        'store' => route('api_alliance_store'),
        'message' => route('api_alliance_message'),
        'leave' => route('api_alliance_leave'),
        'invite' => route('api_alliance_invite'),
        'works' => route('api_alliance_works'),
        'aid' => route('api_alliance_aid'),
        'defense' => route('api_alliance_defense'),
        'council' => route('api_alliance_council'),
        'war' => route('api_alliance_war'),
        'declare' => $id('api_alliance_war_store'),
        'join' => $id('api_alliance_join'),
        'request' => $id('api_alliance_request_accept'),
        'member' => $id('api_alliance_member_update'),
    ];
    $translations = [
        'failed' => __('messages.alliance.failed'),
        'invited' => __('messages.alliance.invite_sent'),
        'leave' => __('messages.alliance.leave_confirm'),
        'dissolve' => __('messages.alliance.dissolve_confirm'),
        'kick' => __('messages.alliance.kick_confirm'),
        'leader' => __('messages.alliance.leader_confirm'),
        'declare' => __('messages.war.declare_confirm', ['name' => '__name__']),
        'surrender' => __('messages.war.surrender_confirm'),
        'noticeEmpty' => __('messages.aid.notice_empty'),
        'aidSent' => __('messages.aid.sent'),
        'circularSent' => __('messages.aid.circular_sent'),
        'stationSent' => __('messages.station.sent'),
        'called' => __('messages.station.called'),
        'shield' => __('messages.station.shield_confirm', ['cost' => config('game.shield.solarion_count')]),
        'shieldSent' => __('messages.station.shield_sent'),
        'yes' => __('messages.alliance.yes'),
        'cancel' => __('messages.cancel'),
    ];
@endphp
<alliance :urls='@json($urls)' :translations='@json($translations, JSON_HEX_APOS)' inline-template>
    <div class="alliance modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title alliance-title">
                        <template v-if="alliance"><img :src="alliance.logo" alt=""> <span>[@{{ alliance.tag }}] @{{ alliance.name }}</span></template>
                        <template v-else>{{ __('messages.alliance.plural') }}</template>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>

                <template v-if="isLoaded">
                    <div v-if="!isSelectedTab('aid') && !isSelectedTab('defense') && !isSelectedTab('works') && !isSelectedTab('council') && !isSelectedTab('war')" class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-alliance') }}')">
                        <p>{{ __('messages.alliance.banner') }}</p>
                    </div>
                    <div v-if="alliance" class="modal-body">
                        <p v-if="alliance.description" class="message-text">@{{ alliance.description }}</p>
                        <ul class="nav nav-tabs nav-fill">
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('chat')}" href="#" @click.prevent="select('chat')">
                                    {{ __('messages.alliance.chat') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('members')}" href="#" @click.prevent="select('members')">
                                    {{ __('messages.alliance.members') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('aid')}" href="#" @click.prevent="select('aid')">
                                    {{ __('messages.aid.title') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('defense')}" href="#" @click.prevent="select('defense')">
                                    {{ __('messages.station.title') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('works')}" href="#" @click.prevent="select('works')">
                                    {{ __('messages.megastructure.plural') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('council')}" href="#" @click.prevent="select('council')">
                                    {{ __('messages.council.title') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('war')}" href="#" @click.prevent="select('war')">
                                    {{ __('messages.war.title') }}
                                </a>
                            </li>
                            @if (config('game.territory.is_enabled'))
                                <li class="nav-item">
                                    <a class="nav-link" href="#" @click.prevent="openTerritory()">{{ __('messages.territory.title') }}</a>
                                </li>
                            @endif
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('list')}" href="#" @click.prevent="select('list')">
                                    {{ __('messages.alliance.plural') }}
                                </a>
                            </li>
                            <li v-if="isLeader" class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('edit')}" href="#" @click.prevent="select('edit')">
                                    {{ __('messages.alliance.edit') }}
                                </a>
                            </li>
                        </ul>
                    </div>
                    <template v-else>
                        <div class="modal-body">
                            <p>{{ __('messages.alliance.none') }}</p>
                            <p>{{ __('messages.alliance.benefits') }}</p>
                            <button v-if="!isFounding" type="button" class="btn btn-success" @click="isFounding = true">
                                <i class="fas fa-flag"></i>
                                {{ __('messages.alliance.found') }}
                            </button>
                            <form v-else method="post" @submit.prevent="found()">
                                @include('partials.alliance-form')
                                <button type="submit" class="btn btn-success" :disabled="isSubmitted">
                                    {{ __('messages.alliance.found') }}
                                    <i class="fas fa-bolt"></i> @{{ data.cost | number }}
                                </button>
                                <button type="button" class="btn btn-link" @click="isFounding = false">
                                    {{ __('messages.cancel') }}
                                </button>
                            </form>
                        </div>
                        <div v-if="data.invitations.length" class="modal-body separator">
                            <h5>{{ __('messages.alliance.invitations') }}</h5>
                            <div v-for="invitation in data.invitations" :key="invitation.id" class="alliance-item">
                                <span class="alliance-member"><img :src="invitation.logo" alt=""><strong>[@{{ invitation.tag }}] @{{ invitation.name }}</strong></span>
                                <div class="alliance-actions">
                                    <button type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="join({id: invitation.id, is_invited: true})">
                                        {{ __('messages.alliance.accept') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="decline(invitation)">
                                        {{ __('messages.alliance.decline') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div v-if="failure" class="modal-body separator">
                        <p class="highlight-danger mb-0" role="alert">@{{ failure }}</p>
                    </div>

                    <div v-if="alliance && isSelectedTab('chat')" class="modal-body separator">
                        <div ref="conversation" class="message-conversation" tabindex="0">
                            <button v-if="messagePage < lastMessagePage" type="button" class="btn btn-sm btn-link btn-block" @click="fetchMessages(messagePage + 1)">
                                {{ __('messages.alliance.more') }}
                            </button>
                            <template v-for="item in messages">
                                <p v-if="item.event" :key="item.id" class="alliance-event">
                                    @{{ item.event }} <small>@{{ item.created_at | fromNow }}</small>
                                </p>
                                <div v-else :key="item.id" class="message-bubble" :class="{own: item.is_own}">
                                    <a v-if="!item.is_own && item.username" href="#" @click.prevent="openUser(item.username)">@{{ item.username }}</a>
                                    <div class="message-content">@{{ item.message }}</div>
                                    <small>@{{ item.created_at | fromNow }}</small>
                                    <button v-if="!item.is_own && item.username" type="button" class="report-link" title="{{ __('messages.report.title') }}" @click="report(item)">
                                        <i class="fas fa-flag"></i><span class="sr-only">{{ __('messages.report.title') }}</span>
                                    </button>
                                </div>
                            </template>
                        </div>
                        <form method="post" class="input-group" @submit.prevent="write()">
                            <input type="text"
                                   class="form-control"
                                   maxlength="2000"
                                   autocomplete="off"
                                   aria-label="{{ __('validation.attributes.message') }}"
                                   placeholder="{{ __('validation.attributes.message') }}"
                                   v-model="message">
                            <div class="input-group-append">
                                <button type="submit" class="btn btn-primary" :disabled="isSubmitted || !message.trim()" title="{{ __('messages.message.send') }}">
                                    <i class="fas fa-paper-plane"></i>
                                </button>
                            </div>
                        </form>
                    </div>

                    @include('partials.alliance-aid')
                    @include('partials.alliance-defense')
                    @include('partials.alliance-works')
                    @include('partials.alliance-council')
                    @include('partials.alliance-war')

                    <template v-if="alliance && isSelectedTab('members')">
                        <div v-if="isOfficer" class="modal-body separator">
                            <form method="post" class="input-group" @submit.prevent="invite()">
                                <input type="text"
                                       class="form-control"
                                       maxlength="20"
                                       autocomplete="off"
                                       aria-label="{{ __('messages.alliance.invite_player') }}"
                                       placeholder="{{ __('messages.alliance.invite_player') }}"
                                       v-model="invited">
                                <div class="input-group-append">
                                    <button type="submit" class="btn btn-success" :disabled="isSubmitted || !invited.trim()">
                                        {{ __('messages.alliance.invite') }}
                                    </button>
                                </div>
                            </form>
                            <p v-if="error('username')" class="highlight-danger mt-2 mb-0" role="alert">@{{ error('username') }}</p>
                            <p v-if="success" class="highlight-success mt-2 mb-0" role="status">@{{ success }}</p>
                            <div v-for="request in alliance.requests" :key="request.id" class="alliance-item">
                                <span>
                                    <a href="#" @click.prevent="openUser(request.username)">@{{ request.username }}</a>
                                    <small>
                                        {{ __('validation.attributes.level') }} @{{ request.level }}<template v-if="request.is_invitation">, {{ __('messages.alliance.invited') }}</template>
                                    </small>
                                </span>
                                <div class="alliance-actions">
                                    <button v-if="!request.is_invitation" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="accept(request)">
                                        {{ __('messages.alliance.accept') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="reject(request)">
                                        <template v-if="request.is_invitation">{{ __('messages.cancel') }}</template>
                                        <template v-else>{{ __('messages.alliance.decline') }}</template>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div v-for="member in alliance.members" :key="member.username" class="modal-body separator tile alliance-item">
                            <div class="alliance-member"><img :class="member.frame && `frame-${member.frame}`" :src="member.avatar" alt=""><span>
                                <span v-if="member.is_online" class="is-online" title="online"></span>
                                <a href="#" @click.prevent="openUser(member.username)">@{{ member.username }}</a>
                                <i v-if="member.is_bot" class="fas fa-robot" title="{{ __('messages.bot.singular') }}"></i>
                                <br>
                                <small>
                                    @foreach (__('messages.alliance.role') as $role => $title)
                                        <template v-if="member.role === {{ $role }}">{{ $title }}</template>
                                    @endforeach
                                    · {{ __('validation.attributes.level') }} @{{ member.level }}
                                    · {{ __('validation.attributes.planet') }}: @{{ member.planet_count }}
                                    <template v-if="member.last_login">· {{ __('messages.alliance.last_login') }} @{{ member.last_login | fromNow }}</template>
                                </small>
                            </span></div>
                            <div v-if="!member.is_own && data.role > member.role" class="alliance-actions">
                                <template v-if="isLeader && member.can_promote">
                                    <button v-if="member.role === 0" type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="changeRole(member, 1)">
                                        {{ __('messages.alliance.role.1') }}
                                    </button>
                                    <button v-else type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="changeRole(member, 0)">
                                        {{ __('messages.alliance.role.0') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="changeRole(member, 2)">
                                        {{ __('messages.alliance.role.2') }}
                                    </button>
                                </template>
                                <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="kick(member)">
                                    {{ __('messages.alliance.kick') }}
                                </button>
                            </div>
                        </div>
                        <div class="modal-body separator text-center">
                            <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="leave()">
                                {{ __('messages.alliance.leave') }}
                            </button>
                        </div>
                    </template>

                    <div v-if="alliance && isLeader && isSelectedTab('edit')" class="modal-body separator">
                        @include('partials.picture', [
                            'url' => route('api_alliance_logo'), 'names' => App\Game\PictureManager::LOGOS, 'value' => 'alliance.logo', 'changed' => 'logoChanged()',
                            'title' => __('messages.picture.logo'), 'help' => __('messages.picture.logo_help'),
                        ])
                    </div>
                    <form v-if="alliance && isLeader && isSelectedTab('edit')" method="post" class="modal-body separator" @submit.prevent="edit()">
                        @include('partials.alliance-form')
                        <button type="submit" class="btn btn-primary" :disabled="isSubmitted">
                            {{ __('messages.save') }}
                        </button>
                        <button type="button" class="btn btn-danger" :disabled="isSubmitted" @click="dissolve()">
                            {{ __('messages.alliance.dissolve') }}
                        </button>
                    </form>

                    <template v-if="!alliance || isSelectedTab('list')">
                        <div class="modal-body separator">
                            <input type="search"
                                   class="form-control"
                                   maxlength="30"
                                   aria-label="{{ __('messages.alliance.search') }}"
                                   placeholder="{{ __('messages.alliance.search') }}"
                                   v-model="search"
                                   @input="searchLater()">
                            <p v-if="!list.total" class="text-center mt-3 mb-0">{{ __('messages.alliance.empty') }}</p>
                        </div>
                        <div v-for="(item, index) in list.data" :key="item.id" class="modal-body separator tile alliance-item">
                            <div class="alliance-member"><img :src="item.logo" alt="" loading="lazy"><span>
                                <strong>@{{ (page - 1) * 10 + index + 1 }}. [@{{ item.tag }}] @{{ item.name }}</strong>
                                <br>
                                <small>
                                    {{ __('messages.alliance.member_count') }}: @{{ item.member_count }} / @{{ data.limit }}
                                    · {{ __('messages.alliance.power') }}: @{{ item.experience | number }}
                                </small>
                                <span v-if="item.description" class="message-text d-block">@{{ item.description }}</span>
                            </span></div>
                            <div v-if="!alliance" class="alliance-actions">
                                <button v-if="item.is_requested" type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="decline(item)">
                                    {{ __('messages.alliance.requested') }}
                                </button>
                                <button v-else type="button" class="btn btn-sm btn-success" :disabled="isSubmitted || item.is_full" @click="join(item)">
                                    <template v-if="item.is_full">{{ __('messages.alliance.full') }}</template>
                                    <template v-else-if="item.is_open || item.is_invited">{{ __('messages.alliance.join') }}</template>
                                    <template v-else>{{ __('messages.alliance.request') }}</template>
                                </button>
                            </div>
                        </div>
                        <div v-if="list.last_page > 1" class="modal-footer d-flex justify-content-between">
                            <button type="button" class="btn btn-primary" :disabled="page < 2" @click="fetchList(page - 1)">
                                <i class="fas fa-arrow-left"></i>
                            </button>
                            <button type="button" class="btn btn-primary" :disabled="page >= list.last_page" @click="fetchList(page + 1)">
                                <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                    </template>
                </template>
            </div>
        </div>
    </div>
</alliance>
