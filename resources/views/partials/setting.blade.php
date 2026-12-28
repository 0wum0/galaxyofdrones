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
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (App\Support\Universe::isSeason() ? ['sound' => 'messages.sound.plural'] : ['profile' => 'messages.profile', 'sound' => 'messages.sound.plural', 'discord' => 'Discord'] + (config('game.push.is_enabled') ? ['push' => 'messages.push.singular'] : []) + (auth()->user()->can('viewDeveloperSetting') ? ['developer' => 'messages.developer'] : []) as $tab => $title)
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
                    @include('partials.setting-discord')
                    @if (config('game.push.is_enabled'))
                        @include('partials.setting-push')
                    @endif
                @endunless

                @include('partials.setting-sound')

                @can('viewDeveloperSetting')
                    @include('partials.setting-developer')
                @endcan
            </div>
        </div>
    </div>
</setting>
