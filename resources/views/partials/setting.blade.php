<setting url="{{ route('api_user_update') }}" inline-template>
    <div class="setting modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.setting.plural') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-setting') }}')">
                    <p>{{ __('messages.banner.setting') }}</p>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (App\Support\Universe::isSeason() ? ['sound' => 'messages.sound.plural', 'effect' => 'messages.effect.plural'] + ($pushKey ? ['push' => 'messages.push.singular'] : []) : ['profile' => 'messages.profile', 'sound' => 'messages.sound.plural', 'effect' => 'messages.effect.plural', 'discord' => 'Discord', 'wear' => 'messages.wear.title'] + ($pushKey ? ['push' => 'messages.push.singular'] : []) + (auth()->user()->can('viewDeveloperSetting') ? ['developer' => 'messages.developer'] : []) as $tab => $title)
                            <li class="nav-item">
                                <a class="nav-link"
                                   :class="{active: isSelectedTab('{{ $tab }}')}"
                                   href="#"
                                   @click.prevent="selectTab('{{ $tab }}')">
                                    {{ __($title) }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @unless (App\Support\Universe::isSeason())
                    @include('partials.setting-profile')
                    @include('partials.setting-two-factor')
                    @if (config('game.vacation.is_enabled'))
                        @include('partials.setting-vacation')
                    @endif
                    @unless (auth()->user()->isAdmin())
                        @include('partials.setting-account')
                    @endunless
                    @include('partials.setting-discord')
                    @include('partials.setting-wear')
                @endunless

                @include('partials.setting-sound')
                @include('partials.setting-effect')

                @if ($pushKey)
                    @include('partials.setting-push')
                @endif

                @can('viewDeveloperSetting')
                    @include('partials.setting-developer')
                @endcan

                @include('partials.languages')
                @include('partials.legal-links')
            </div>
        </div>
    </div>
</setting>
