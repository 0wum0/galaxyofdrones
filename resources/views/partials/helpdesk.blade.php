@php
    use App\Game\NewsManager;
    use App\Models\Ticket;

    $texts = ['failed' => __('messages.forum.failed')];
    $status = function ($value) {
        return collect(trans('messages.ticket.statuses'))->map(fn ($text, $key) =>
            '<span v-if="'.$value.' === \''.$key.'\'" class="badge badge-status is-'.$key.'">'.e($text).'</span>')->implode('');
    };
    $category = function ($value) {
        return collect(trans('messages.ticket.categories'))->map(fn ($text, $key) =>
            '<template v-if="'.$value.' === \''.$key.'\'">'.e($text).'</template>')->implode('');
    };
    $isTeam = auth()->user()?->isTeam();
    $isTeamAdmin = auth()->user()?->isTeamAdmin();
@endphp
<helpdesk url="{{ route('api_ticket') }}" report-url="{{ route('api_team_report') }}" watch-url="{{ route('api_team_watch') }}" :texts="{{ json_encode($texts) }}" inline-template>
    <div class="helpdesk modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <button v-if="view !== 'list'" type="button" class="btn btn-sm btn-outline-primary forum-back" @click="fetchData()">
                        <i class="fas fa-arrow-left"></i><span class="sr-only">{{ __('messages.forum.back') }}</span>
                    </button>
                    <h5 class="modal-title">{{ __('messages.ticket.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <template v-if="view === 'list'">
                    <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-support') }}')">
                        <p>{{ __('messages.ticket.banner') }}</p>
                    </div>
                    <div v-if="data.is_team" class="modal-body">
                        <ul class="nav nav-tabs nav-fill">
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('mine')}" href="#" @click.prevent="select('mine')">{{ __('messages.ticket.mine') }}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('team')}" href="#" @click.prevent="select('team')">
                                    {{ __('messages.ticket.players') }} <span v-if="data.open_count" class="badge badge-danger">@{{ data.open_count }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('reports')}" href="#" @click.prevent="select('reports')">
                                    {{ __('messages.team.reports') }} <span v-if="data.report_count" class="badge badge-danger">@{{ data.report_count }}</span>
                                </a>
                            </li>
                            @if ($isTeamAdmin)
                                <li class="nav-item">
                                    <a class="nav-link" :class="{active: isSelectedTab('watch')}" href="#" @click.prevent="select('watch')">
                                        {{ __('messages.watch.tab') }} <span v-if="data.watch_count" class="badge badge-danger">@{{ data.watch_count }}</span>
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </div>
                    <template v-if="selectedTab !== 'reports' && selectedTab !== 'watch'">
                        <div v-if="isSelectedTab('mine')" class="modal-body separator helpdesk-bar">
                            <span>{{ __('messages.ticket.faq_hint') }}
                                <a href="#" @click.prevent="openFaq()">{{ __('messages.ticket.faq_open') }}</a>
                            </span>
                            <button type="button" class="btn btn-outline-primary" @click="reportBug()"><i class="fas fa-bug"></i> {{ __('messages.bug.title') }}</button>
                            <button type="button" class="btn btn-success" @click="write()"><i class="fas fa-pen"></i> {{ __('messages.ticket.create') }}</button>
                        </div>
                        <p v-if="!data.tickets.data.length" class="modal-body separator text-center mb-0">
                            <template v-if="isSelectedTab('mine')">{{ __('messages.ticket.empty') }}</template>
                            <template v-else>{{ __('messages.ticket.empty_team') }}</template>
                        </p>
                        <button v-for="item in data.tickets.data" :key="item.id" type="button" class="modal-body separator tile forum-topic"
                                :class="{new: item.is_unread || (item.status === 'open' && !item.is_own)}" @click="show(item.id)">
                            <span class="forum-main">
                                <strong>@{{ item.subject }} <span v-if="item.is_unread" class="badge badge-danger">{{ __('messages.mail.new') }}</span></strong>
                                <small>
                                    <template v-if="!item.is_own">@{{ item.username }} · </template>{!! $category('item.category') !!} · @{{ item.updated_at | fromNow }}
                                </small>
                            </span>
                            {!! $status('item.status') !!}
                        </button>
                        @include('partials.pager')
                    </template>
                    @if ($isTeamAdmin)
                        <template v-if="isSelectedTab('watch') && cases">
                            <p class="modal-body separator mb-0">{{ __('messages.watch.help') }}</p>
                            <p v-if="!cases.length" class="modal-body separator text-center mb-0">{{ __('messages.watch.empty') }}</p>
                            <form v-for="item in cases" :key="item.id" class="modal-body separator tile" @submit.prevent="decideCase(item)">
                                <div class="alliance-row">
                                    <img class="art" :src="item.avatar" alt="">
                                    <div class="alliance-text">
                                        <strong><a href="#" @click.prevent="openUser(item.username)">@{{ item.username }}</a></strong>
                                        <small v-if="item.is_watched"><i class="fas fa-eye"></i> {{ __('messages.watch.watching') }}</small>
                                    </div>
                                    <span class="watch-score" :class="`is-${item.level}`">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        @foreach (trans('messages.watch.levels') as $key => $text)<template v-if="item.level === '{{ $key }}'">{{ $text }}</template>@endforeach · @{{ item.score }}
                                    </span>
                                </div>
                                <p v-for="signal in item.signals" :key="signal.id" class="alliance-log">
                                    @{{ signal.text }} <small>+@{{ signal.points }}, @{{ signal.updated_at | fromNow }}</small>
                                </p>
                                <p v-if="!item.can_decide">{{ __('messages.team.not_you') }}</p>
                                <div v-else class="helpdesk-decide">
                                    <select class="form-control" required v-model="decisions[`case-${item.id}`].action" aria-label="{{ __('messages.team.decide') }}">
                                        <option value="" disabled>{{ __('messages.ticket.choose') }}</option>
                                        @foreach (trans('messages.watch.actions') + trans('messages.team.actions') as $key => $text)
                                            <option value="{{ $key }}">{{ $text }}</option>
                                        @endforeach
                                    </select>
                                    <input class="form-control" maxlength="255" v-model="decisions[`case-${item.id}`].note"
                                           placeholder="{{ __('messages.team.note') }}" aria-label="{{ __('messages.team.note') }}">
                                    <button class="btn btn-primary" :disabled="isSubmitted">{{ __('messages.team.decide') }}</button>
                                </div>
                            </form>
                        </template>
                    @endif
                    @if ($isTeam)
                        <template v-if="isSelectedTab('reports') && reports">
                            <p v-if="!reports.reports.length" class="modal-body separator text-center mb-0">{{ __('messages.team.no_reports') }}</p>
                            <form v-for="report in reports.reports" :key="report.username" class="modal-body separator tile" @submit.prevent="decide(report)">
                                <h5><a href="#" @click.prevent="openUser(report.username)">@{{ report.username }}</a></h5>
                                <div v-for="item in report.items" :key="item.id" class="helpdesk-report">
                                    <strong>@foreach (trans('messages.report.reasons') as $key => $text)<template v-if="item.reason === '{{ $key }}'">{{ $text }}</template>@endforeach</strong>
                                    <small>
                                        @foreach (trans('messages.team.types') as $key => $text)<template v-if="item.type === '{{ $key }}'">{{ $text }}</template>@endforeach, @{{ item.created_at | fromNow }}
                                    </small>
                                    <blockquote v-if="item.content">@{{ item.content }}</blockquote>
                                    <p v-if="item.text">@{{ item.text }}</p>
                                </div>
                                <p v-if="!report.can_decide">{{ __('messages.team.not_you') }}</p>
                                <div v-else class="helpdesk-decide">
                                    <select class="form-control" required v-model="decisions[report.username].action" aria-label="{{ __('messages.team.decide') }}">
                                        <option value="" disabled>{{ __('messages.ticket.choose') }}</option>
                                        @foreach (trans('messages.team.actions') as $key => $text)
                                            <option v-if="reports.actions.includes('{{ $key }}')" value="{{ $key }}">{{ $text }}</option>
                                        @endforeach
                                    </select>
                                    <input class="form-control" maxlength="255" v-model="decisions[report.username].note"
                                           placeholder="{{ __('messages.team.note') }}" aria-label="{{ __('messages.team.note') }}">
                                    <button class="btn btn-primary" :disabled="isSubmitted">{{ __('messages.team.decide') }}</button>
                                </div>
                            </form>
                        </template>
                    @endif
                </template>

                <form v-if="view === 'write'" @submit.prevent="create()">
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="required" for="ticket-category">{{ __('messages.ticket.category') }}</label>
                            <select id="ticket-category" class="form-control form-control-lg" required v-model="form.category">
                                <option value="" disabled>{{ __('messages.ticket.choose') }}</option>
                                @foreach (Ticket::CATEGORIES as $key)
                                    <option value="{{ $key }}">{{ __("messages.ticket.categories.{$key}") }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="required" for="ticket-subject">{{ __('messages.ticket.subject') }}</label>
                            <input id="ticket-subject" class="form-control form-control-lg" minlength="3" maxlength="120" required v-model="form.subject">
                        </div>
                        <div class="form-group">
                            <label class="required" for="ticket-body">{{ __('messages.ticket.body') }}</label>
                            <textarea id="ticket-body" class="form-control" rows="6" maxlength="5000" required v-model="form.body"></textarea>
                        </div>
                        <small><i class="fas fa-lock"></i> {{ __('messages.ticket.body_help') }}</small>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-success btn-lg btn-block" :disabled="isSubmitted">{{ __('messages.ticket.send') }}</button>
                    </div>
                </form>

                <template v-if="view === 'ticket'">
                    <div class="modal-body forum-head">
                        <div>
                            <h4>@{{ ticket.ticket.subject }} {!! $status('ticket.ticket.status') !!}</h4>
                            <small>
                                <template v-if="!ticket.ticket.is_own"><a href="#" @click.prevent="openUser(ticket.ticket.username)">@{{ ticket.ticket.username }}</a> · </template>{!! $category('ticket.ticket.category') !!}
                            </small>
                        </div>
                        <button v-if="ticket.ticket.status !== 'closed'" type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="change('closed')">
                            <i class="fas fa-check"></i> {{ __('messages.ticket.close') }}
                        </button>
                        <button v-else type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="change('open')">
                            <i class="fas fa-undo"></i> {{ __('messages.ticket.reopen') }}
                        </button>
                    </div>
                    <div class="modal-body separator">
                        <div ref="conversation" class="message-conversation" tabindex="0">
                            <div v-for="item in ticket.messages" :key="item.id" class="message-bubble" :class="{own: item.is_own}">
                                <small v-if="item.is_team"><i class="fas fa-user-shield"></i> {{ __('messages.ticket.team') }} (@{{ item.author }})</small>
                                <div class="message-content">@{{ item.text }}</div>
                                <a v-if="pictures[item.id]" :href="pictures[item.id]" target="_blank" rel="noopener"><img class="bug-picture" :src="pictures[item.id]" alt="{{ __('messages.bug.picture') }}"></a>
                                <details v-if="item.device" class="bug-device">
                                    <summary>{{ __('messages.bug.device') }}</summary>
                                    <dl>
                                        @foreach (trans('messages.bug.fields') as $key => $text)
                                            <template v-if="item.device.{{ $key }}"><dt>{{ $text }}</dt><dd>@{{ item.device.{!! $key !!} }}</dd></template>
                                        @endforeach
                                    </dl>
                                </details>
                                <small>@{{ item.created_at | fromNow }}</small>
                            </div>
                        </div>
                        <form @submit.prevent="reply()">
                            <label for="ticket-reply">{{ __('messages.ticket.answer') }}</label>
                            <textarea id="ticket-reply" class="form-control" rows="3" maxlength="5000" required v-model="body"></textarea>
                            <button class="btn btn-success mt-2" :disabled="isSubmitted"><i class="fas fa-paper-plane"></i> {{ __('messages.ticket.answer_send') }}</button>
                        </form>
                    </div>
                </template>

                <p v-if="error" class="modal-body separator highlight-danger mb-0" role="alert">@{{ error }}</p>
            </div>
        </div>
    </div>
</helpdesk>
