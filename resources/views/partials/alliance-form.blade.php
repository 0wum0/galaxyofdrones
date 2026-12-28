@foreach (['name' => 30, 'tag' => 5] as $name => $length)
    <div class="form-group">
        <label class="required" for="alliance-{{ $name }}">
            {{ __("messages.alliance.{$name}") }}
        </label>
        <input id="alliance-{{ $name }}"
               class="form-control"
               :class="{'is-invalid': error('{{ $name }}')}"
               type="text"
               autocomplete="off"
               maxlength="{{ $length }}"
               v-model="form.{{ $name }}" required>
        @if ($name === 'tag')
            <small>{{ __('messages.alliance.tag_help') }}</small>
        @endif
        <span v-if="error('{{ $name }}')" class="invalid-feedback">@{{ error('{!! $name !!}') }}</span>
    </div>
@endforeach
<div class="form-group">
    <label for="alliance-description">
        {{ __('messages.alliance.description') }}
    </label>
    <textarea id="alliance-description" class="form-control" rows="3" maxlength="1000" v-model="form.description"></textarea>
</div>
<div class="form-group">
    <div class="custom-control custom-checkbox">
        <input id="alliance-open" class="custom-control-input" type="checkbox" v-model="form.is_open">
        <label class="custom-control-label" for="alliance-open">{{ __('messages.alliance.is_open') }}</label>
    </div>
</div>
