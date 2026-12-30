{{-- A picture of the game: $name, $value and $label. The dialog is a part of the page. --}}
<button type="button" class="image-picker {{ $class ?? '' }}" data-image-picker>
    <img src="{{ $value ? App\Game\NewsManager::image($value) : '' }}" alt="">
    <span><i class="fas fa-image"></i> {{ $label }}</span>
    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
</button>
