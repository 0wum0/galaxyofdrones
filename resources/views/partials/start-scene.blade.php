{{-- The space behind the pages without a game. It has to stay outside of the Vue application. --}}
<div class="start-scene" aria-hidden="true">
    <div class="start-scene-bg" style="background-image: url('{{ mix('images/start-bg.webp') }}')"></div>
    <img class="start-scene-ship" src="{{ mix('images/start-ship.webp') }}" alt="">
    @foreach ([10, 12, 18, 15] as $index => $unit)
        <img class="start-scene-drone start-scene-drone-{{ $index + 1 }}" src="{{ mix("images/unit-{$unit}.webp") }}" alt="">
    @endforeach
</div>
