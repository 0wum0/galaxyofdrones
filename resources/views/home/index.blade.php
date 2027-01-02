@extends('layouts.stage')

@if (App\Support\AndroidApp::isRequest())
    @push('engine')
        <script>window.GALAXY = {{ Illuminate\Support\Js::from(App\Support\AndroidApp::galaxy()) }};</script>
        <script src="{{ mix('js/galaxy.js') }}"></script>
    @endpush
@endif

@section('content')
    @include('partials.navigation')
    @includeWhen(App\Game\VisitManager::isEnabled(), 'partials.visit')

    <router-view :width="1920"
                 :height="1080"
                 background-texture="{{ asset('images/planet-__resource__-bg.webp') }}"
                 grid-texture-atlas="{{ mix('images/sprite-grid.webp') }}"
                 level-texture-atlas="{{ mix('images/building-level.webp') }}"
                 structure-texture-atlas="{{ mix('images/building-structure.webp') }}"
                 :size="{{ App\Starmap\Generator::SIZE }}"
                 :max-zoom="{{ App\Starmap\Renderer::MAX_ZOOM_LEVEL }}"
                 geo-json-url="{{ route('api_starmap_geo_json', ['__zoom__', '__bounds__']) }}"
                 tile-url="{{ asset(App\Support\Universe::isSeason() ? 'tile-season/{z}/{x}/{y}.png' : 'tile/{z}/{x}/{y}.png') }}{{ ($version = App\Starmap\Renderer::version()) ? "?v={$version}" : '' }}"
                 :resources='@json(App\Models\Resource::all()->mapWithKeys(fn ($resource) => [$resource->id => $resource->translation('name')]), JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)'
                 image-path="{{ asset('images') }}"
                 zoom-in-title="{{ __('messages.zoom_in') }}"
                 zoom-out-title="{{ __('messages.zoom_out') }}"
                 territory-url="{{ config('game.territory.is_enabled') ? route('api_territory') : '' }}"
                 territory-title="{{ __('messages.territory.title') }}"
                 discovery-title="{{ __('messages.discovery.title') }}"
                 bookmark-title="{{ __('messages.bookmark.plural') }}"></router-view>

    @include('partials.construction')
    @include('partials.upgrade')
    @include('partials.upgrade-all')
    @include('partials.demolish')
    @include('partials.discovery')
    @include('partials.bookmark')
    @include('partials.move')
    @include('partials.planet')
    @include('partials.star')
@endsection
