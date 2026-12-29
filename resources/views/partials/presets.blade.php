<div v-if="usablePresets.length || Object.keys(chosenShips).length" class="modal-body separator presets">
    <h6><img src="{{ App\Game\NewsManager::image('fleet-preset') }}" alt=""> {{ __('messages.preset.title') }}</h6>
    <div class="presets-list">
        <span v-for="preset in usablePresets" :key="preset.id" class="btn-group">
            <button type="button" class="btn btn-sm btn-primary" @click="usePreset(preset)">@{{ preset.name }}</button>
            <button type="button" class="btn btn-sm btn-outline-primary" title="{{ __('messages.preset.delete') }}" aria-label="{{ __('messages.preset.delete') }}" :disabled="isPresetSubmitted" @click="deletePreset(preset)"><i class="fas fa-times"></i></button>
        </span>
        <button v-if="presetName === undefined && Object.keys(chosenShips).length" type="button" class="btn btn-sm btn-success" @click="presetName = ''"><i class="fas fa-save"></i> {{ __('messages.preset.save_help') }}</button>
    </div>
    <form v-if="presetName !== undefined" class="input-group input-group-sm mt-2" @submit.prevent="savePreset()">
        <input v-model.trim="presetName" type="text" class="form-control" maxlength="30" placeholder="{{ __('messages.preset.name') }}" aria-label="{{ __('messages.preset.name') }}">
        <div class="input-group-append">
            <button type="submit" class="btn btn-success" :disabled="isPresetSubmitted || !presetName">{{ __('messages.preset.save') }}</button>
        </div>
    </form>
    <p v-if="presetHint" class="highlight-warning mb-0 mt-2" role="status">@{{ presetHint }}</p>
</div>
