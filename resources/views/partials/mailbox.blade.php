@php
    use App\Game\MailboxManager;

    $icons = [
        MailboxManager::PLAYERS => 'fa-comment-dots',
        MailboxManager::SYSTEM => 'fa-satellite-dish',
        MailboxManager::MISSIONS => 'fa-clipboard-list',
        MailboxManager::ESPIONAGE => 'fa-user-secret',
        MailboxManager::BATTLES => 'fa-crosshairs',
        MailboxManager::EXPEDITIONS => 'fa-compass',
    ];
@endphp
<mailbox read-url="{{ route('api_message_read') }}" inline-template>
    <div class="mailbox modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.mailbox') }}
                    </h5>
                    <button v-if="total" type="button" class="btn btn-sm btn-outline-primary ml-auto" @click="readAll()">
                        <i class="fas fa-check-double"></i> {{ __('messages.mail.read_all') }}
                    </button>
                    <button type="button" class="close" :class="{'ml-2': total}" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-mailbox') }}')">
                    <p>{{ __('messages.banner.mailbox') }}</p>
                </div>
                <div class="mail">
                    <nav class="mail-nav" aria-label="{{ __('messages.mailbox') }}">
                        @foreach ($icons as $category => $icon)
                            <button type="button" :class="{active: isSelectedTab('{{ $category }}')}"
                                    :aria-pressed="isSelectedTab('{{ $category }}') ? 'true' : 'false'" @click="selectTab('{{ $category }}')">
                                <i class="fas fa-fw {{ $icon }}"></i>
                                <span>{{ __("messages.mail.categories.{$category}") }}</span>
                                <b v-if="counts.{{ $category }}" class="badge badge-danger" v-text="counts.{{ $category }}"></b>
                            </button>
                        @endforeach
                    </nav>
                    <div class="mail-content">
                        @foreach ($icons as $category => $icon)
                            <p v-if="isSelectedTab('{{ $category }}')" class="modal-body mail-help">{{ __("messages.mail.help.{$category}") }}</p>
                        @endforeach
                        <div v-if="isSelectedTab('missions')" class="modal-body separator">
                            <div class="btn-group" role="group">
                                @foreach (['new', 'done'] as $list)
                                    <button type="button" class="btn btn-sm" :class="missions === '{{ $list }}' ? 'btn-primary' : 'btn-outline-primary'"
                                            :aria-pressed="missions === '{{ $list }}' ? 'true' : 'false'" @click="missions = '{{ $list }}'">
                                        {{ __("messages.mail.missions_{$list}") }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <div v-if="isSelectedTab('espionage')" class="modal-body separator mail-actions">
                            <div class="btn-group" role="group">
                                @foreach (['scouts', 'spies'] as $list)
                                    <button type="button" class="btn btn-sm" :class="espionage === '{{ $list }}' ? 'btn-primary' : 'btn-outline-primary'"
                                            :aria-pressed="espionage === '{{ $list }}' ? 'true' : 'false'" @click="espionage = '{{ $list }}'">
                                        {{ __("messages.mail.{$list}") }}
                                    </button>
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-sm btn-success" @click="openEspionage()">
                                <i class="fas fa-broadcast-tower"></i> {{ __('messages.mail.posts') }}
                            </button>
                        </div>
                        @include('partials.conversation-log')
                        @include('partials.message-log', ['tab' => "isSelectedTab('system')", 'type' => 'system', 'empty' => 'messages.mail.no_system'])
                        @include('partials.message-log', ['tab' => "isSelectedTab('missions') && missions === 'new'", 'type' => 'mission', 'empty' => 'messages.mission.empty'])
                        @include('partials.mission-log')
                        @include('partials.battle-log', ['tab' => "isSelectedTab('espionage') && espionage === 'scouts'", 'type' => 'scout', 'empty' => 'messages.mail.no_espionage'])
                        @include('partials.battle-log', ['tab' => "isSelectedTab('battles')", 'type' => 'battle', 'empty' => 'messages.battle_log.empty'])
                        @include('partials.message-log', ['tab' => "isSelectedTab('espionage') && espionage === 'spies'", 'type' => 'spy', 'empty' => 'messages.mail.no_spies'])
                        @include('partials.expedition-log')
                    </div>
                </div>
            </div>
        </div>
    </div>
</mailbox>
