@php
    $translations = [
        'joined' => __('messages.user.joined', [
            'datetime' => '__datetime__',
        ]),
        'confirm' => __('messages.picture.reset_confirm'),
        'yes' => __('messages.alliance.yes'),
        'cancel' => __('messages.cancel'),
    ];
@endphp
<profile url="{{ route('api_user_show', '__user__') }}"
         invite-url="{{ route('api_alliance_invite') }}"
         reset-url="{{ route('api_picture_reset_avatar', '__user__') }}"
         reset-logo-url="{{ str_replace('/0', '/__id__', route('api_picture_reset_logo', 0)) }}"
         block-url="{{ route('api_block_update', '__user__') }}"
         :translations='@json($translations)' inline-template>
    <div class="profile modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        @{{ username }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row info-row">
                        <div class="col-lg-6 text-center">
                            <div class="profile-pictures">
                                <figure v-if="data.avatar">
                                    <img :src="data.avatar" :alt="username">
                                    <figcaption v-if="data.can_reset && data.has_own_avatar">
                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="resetPicture(resetUrl.replace('__user__', encodeURIComponent(username)))">{{ __('messages.picture.reset') }}</button>
                                    </figcaption>
                                </figure>
                                <figure v-if="data.alliance" class="is-logo">
                                    <img :src="data.alliance.logo" :alt="data.alliance.name">
                                    <figcaption>[@{{ data.alliance.tag }}]
                                        <button v-if="data.can_reset && data.alliance.has_own_logo" type="button" class="btn btn-sm btn-outline-danger" @click="resetPicture(resetLogoUrl.replace('__id__', data.alliance.id))">{{ __('messages.picture.reset_logo') }}</button>
                                    </figcaption>
                                </figure>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <h5>
                                @{{ data.username_with_level }}
                            </h5>
                            @foreach (['admin', 'moderator'] as $role)
                                <p v-if="data.role === '{{ $role }}'">
                                    <span class="badge badge-team"><i class="fas fa-user-shield"></i> {{ __("messages.team.{$role}") }}</span>
                                </p>
                            @endforeach
                            <p v-if="data.title" class="highlight-warning">
                                <i class="fas fa-medal"></i>
                                @{{ data.title }}
                            </p>
                            <p v-if="data.bounty" class="highlight-danger">
                                <i class="fas fa-crosshairs"></i>
                                {{ __('messages.fairness.bounty') }}: @{{ data.bounty | number }} {{ __('validation.attributes.energy') }}
                            </p>
                            <p v-if="data.is_on_vacation" class="highlight-success">
                                <i class="fas fa-umbrella-beach"></i>
                                {{ __('messages.vacation.badge') }}
                            </p>
                            <p v-if="data.is_newcomer" class="highlight-success">
                                <i class="fas fa-shield-alt"></i>
                                {{ __('messages.fairness.newcomer') }}
                            </p>
                            <p v-if="data.alliance">
                                <i class="fas fa-users"></i>
                                <a href="#" @click.prevent="openAlliance()">[@{{ data.alliance.tag }}] @{{ data.alliance.name }}</a>
                            </p>
                            <p v-if="data.can_invite">
                                <button type="button" class="btn btn-sm btn-success" :disabled="isInvited" @click="invite()">
                                    <i class="fas fa-users"></i>
                                    <template v-if="isInvited">{{ __('messages.alliance.invite_sent') }}</template>
                                    <template v-else>{{ __('messages.alliance.invite') }}</template>
                                </button>
                            </p>
                            <p v-if="data.is_bot">
                                <i class="fas fa-robot"></i>
                                {{ __('messages.bot.description') }}
                            </p>
                            <p>
                                @{{ joined }}
                            </p>
                            <div class="attribute-row" :class="{separator: data.can_block}">
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.experience') }}
                                        </h6>
                                        <h5>
                                            @{{ data.experience | number }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.mission') }}
                                        </h6>
                                        <h5>
                                            @{{ data.mission_count | number }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.expedition') }}
                                        </h6>
                                        <h5>
                                            @{{ data.expedition_count | number }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.planet') }}
                                        </h6>
                                        <h5>
                                            @{{ data.planet_count | number }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.winning_battle') }}
                                        </h6>
                                        <h5 class="highlight-success">
                                            @{{ data.winning_battle_count | number }}
                                        </h5>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="attribute">
                                        <h6>
                                            {{ __('validation.attributes.losing_battle') }}
                                        </h6>
                                        <h5 class="highlight-danger">
                                            @{{ data.losing_battle_count | number }}
                                        </h5>
                                    </div>
                                </div>
                            </div>
                            <div v-if="data.can_block" class="attribute-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <button class="btn btn-success btn-block"
                                                :disabled="isBlocked || data.is_blocked_by"
                                                @click="sendMessage()">
                                            {{ __('messages.message.send') }}
                                        </button>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <button class="btn btn-block"
                                                :class="{'btn-danger': !isBlocked, 'btn-warning': isBlocked}"
                                                @click="toggleBlock()">
                                            <template v-if="!isBlocked">
                                                {{ __('messages.block.singular') }}
                                            </template>
                                            <template v-else>
                                                {{ __('messages.block.unblock') }}
                                            </template>
                                        </button>
                                    </div>
                                </div>
                                <div v-if="!data.is_bot" class="col-12 text-center">
                                    <button type="button" class="btn btn-sm btn-link" @click="report()">
                                        <i class="fas fa-flag"></i>
                                        {{ __('messages.report.title') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <planet-list :is-enabled="isEnabled"
                             url="{{ route('api_planet_all', '__user__') }}"
                             :username="username"
                             :can-move="isRouteName('starmap')"
                             :close="close" inline-template>
                    <div v-if="isEnabled" class="planet-list">
                        <div class="modal-body separator" v-for="planet in data.data">
                            <div class="row compact-row">
                                <div class="col-lg-3 text-center text-lg-left">
                                    <span class="item item-sm" :class="planet.resource_id | item('planet')">
                                        @{{ planet.name }}
                                    </span>
                                </div>
                                <div class="col-lg-3 pt-lg-2 text-center">
                                    <h5>
                                        {{ __('messages.coordinate.x') }}
                                    </h5>
                                    <h5>
                                        @{{ planet.x }}
                                    </h5>
                                </div>
                                <div class="col-lg-3 pt-lg-2 text-center">
                                    <h5>
                                        {{ __('messages.coordinate.y') }}
                                    </h5>
                                    <h5>
                                        @{{ planet.y }}
                                    </h5>
                                </div>
                                <div class="col-lg-3 pt-lg-3">
                                    <button class="btn btn-primary btn-block"
                                            :disabled="!canMove"
                                            @click="move(planet)">
                                        {{ __('messages.move') }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        @include('partials.pager')
                    </div>
                </planet-list>
            </div>
        </div>
    </div>
</profile>
