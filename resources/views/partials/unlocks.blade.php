@inject('newcomer', 'App\Game\NewcomerManager')
@php
    $unlocks = collect(app(App\Game\MenuManager::class)->groups())->flatMap(fn ($group) => $group['items'])
        ->filter(fn ($item) => isset($newcomer::UNLOCKS[$item['key']]) && ! in_array($item['key'], $newcomer::EXPLAINED, true))
        ->map(fn ($item) => ['text' => __("messages.unlock.items.{$item['key']}")] + $item)
        ->values();
@endphp
@if ($newcomer->isCalm(auth()->user()))
    <script>document.body.classList.add('is-calm');</script>
@endif
<unlocks see-url="{{ route('api_task_menu') }}"
         open-url="{{ route('api_task_menu_open') }}"
         :items='@json($unlocks, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="unlocks modal fade" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-lock-open"></i> {{ __('messages.unlock.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <p class="unlocks-banner">{{ __('messages.unlock.banner') }}</p>
                    <button v-for="item in shown" :key="item.key" type="button" class="unlocks-item" @click="visit(item)">
                        <img :src="item.image" alt="">
                        <span>
                            <strong v-text="item.name"></strong>
                            <small v-text="item.text"></small>
                        </span>
                        <i class="fas fa-chevron-right"></i>
                    </button>
                    <p class="unlocks-help">{{ __('messages.unlock.where') }}</p>
                    <button type="button" class="btn btn-success btn-block" data-dismiss="modal">{{ __('messages.unlock.go') }}</button>
                </div>
            </div>
        </div>
    </div>
</unlocks>
