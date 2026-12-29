@php
    use App\Game\PictureManager;
    $pictureTexts = ['saved' => __('messages.picture.saved'), 'file' => __('messages.picture.error.file'), 'failed' => __('messages.alliance.failed')];
@endphp
<picture-chooser url="{{ $url }}" :presets='@json(PictureManager::presets($names))' :value="{{ $value }}" :texts='@json($pictureTexts, JSON_HEX_APOS)' @changed="{{ $changed }}" inline-template>
    <div class="picture-chooser">
        <img class="picture-current" :src="image" alt="">
        <div class="picture-choice">
            <h5>{{ $title }}</h5>
            <p>{{ $help }}</p>
            <div class="picture-presets">
                <button v-for="item in presets" :key="item.name" type="button" :class="{active: image === item.image}" :aria-pressed="image === item.image" :disabled="isSubmitted" @click="choose(item.name)">
                    <img :src="item.image" alt="" loading="lazy">
                </button>
            </div>
            <div class="picture-actions">
                @if (config('game.picture.can_upload'))
                    <label class="btn btn-sm btn-success" :class="{disabled: isSubmitted}">
                        <i class="fas fa-upload"></i> {{ __('messages.picture.upload') }}
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" :disabled="isSubmitted" @change="upload">
                    </label>
                @endif
                <button type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="choose(null)">{{ __('messages.picture.default') }}</button>
            </div>
            @if (config('game.picture.can_upload')) <small>{{ __('messages.picture.rules') }}</small> @endif
            <p v-if="notice" class="highlight-success mb-0" role="status">@{{ notice }}</p>
            <p v-if="error" class="highlight-danger mb-0" role="alert">@{{ error }}</p>
        </div>
    </div>
</picture-chooser>
