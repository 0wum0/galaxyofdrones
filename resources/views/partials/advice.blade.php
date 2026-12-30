@php
    $claim = [
        'id' => 'claim-0',
        'title' => __('messages.advice.types.claim.title'),
        'text' => __('messages.advice.types.claim.text'),
        'image' => App\Game\NewsManager::image('daily-chest-2'),
        'target' => ['event' => 'task-click', 'value' => null],
    ];
@endphp
<advice url="{{ route('api_advice') }}" :claim='@json($claim, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div v-if="advice" class="advice" v-cloak>
        <a href="#" :title="`{{ __('messages.advice.title') }} ${advice.title}`" @click.prevent="open()">
            <img class="art" :src="advice.image" alt="">
            <small>{{ __('messages.advice.title') }}</small>
            <strong>@{{ advice.title }}</strong>
            <p>@{{ advice.text }}</p>
        </a>
        <button type="button" class="advice-next" title="{{ __('messages.advice.other') }}" aria-label="{{ __('messages.advice.other') }}" @click="hide()">
            <i class="fas fa-sync-alt"></i>
        </button>
    </div>
</advice>
