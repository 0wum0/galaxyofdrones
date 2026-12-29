@php
    use App\Game\NewsManager;

    $steps = ['mine' => 'technology-mining', 'energy' => 'technology-energy', 'build' => 'technology-construction', 'fly' => 'fleet-group'];
    $links = [
        'task' => ['contract-delivery', "'task', 'daily'"], 'starmap' => ['discovery-map', "'starmap'"],
        'mothership' => ['technology-network', "'mothership'"], 'alliance' => ['news-alliance', "'alliance'"],
        'forum' => ['forum-general', "'forum'"], 'faq' => ['forum-question', "'faq'"],
    ];
@endphp
<div class="welcome">
    <div class="welcome-banner" style="background-image: url('{{ NewsManager::image('banner-welcome') }}')">
        <small>{{ __('messages.welcome.badge') }}</small>
        <h3>{{ __('messages.welcome.title', ['name' => auth()->user()->username]) }}</h3>
    </div>
    <div class="welcome-hello">
        <img class="art" src="{{ NewsManager::image('campaign-funke') }}" alt="">
        <p>{{ __('messages.welcome.hello') }}</p>
    </div>
    <h5>{{ __('messages.welcome.loop') }}</h5>
    <ol class="welcome-steps">
        @foreach ($steps as $step => $image)
            <li>
                <img src="{{ NewsManager::image($image) }}" alt="">
                <strong>{{ __("messages.welcome.steps.{$step}.0") }}</strong>
                <span>{{ __("messages.welcome.steps.{$step}.1") }}</span>
            </li>
        @endforeach
    </ol>
    <h5>{{ __('messages.welcome.places') }}</h5>
    <p>{{ __('messages.welcome.places_help') }}</p>
    <div class="welcome-links">
        @foreach ($links as $link => [$image, $target])
            <button type="button" @click="go({{ $target }})">
                <img src="{{ NewsManager::image($image) }}" alt="">
                <span><strong>{{ __("messages.welcome.links.{$link}.0") }}</strong><small>{{ __("messages.welcome.links.{$link}.1") }}</small></span>
            </button>
        @endforeach
    </div>
    <h5>{{ __('messages.welcome.tips') }}</h5>
    <ul class="welcome-tips">
        @foreach (trans('messages.welcome.tip') as $tip)
            <li><i class="fas fa-star"></i> {{ $tip }}</li>
        @endforeach
    </ul>
    <p class="mb-0">{{ __('messages.welcome.end') }}</p>
</div>
