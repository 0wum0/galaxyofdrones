<div v-if="isSupportType" class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title">
            {{ __('messages.movement.support') }}
        </h5>
        <button type="button" class="close" data-dismiss="modal">
            &times;
        </button>
    </div>

    <div v-if="selected.is_ally" class="modal-body">
        <p class="highlight-warning mb-0">{{ __('messages.alliance.support_hint') }}</p>
    </div>

    @include('partials.time')
    @include('partials.move-origin')
    @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'commanderId'])
    @include('partials.presets')
    @include('partials.support')
</div>
