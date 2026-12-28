<span class="reward">
    <span v-if="{{ $reward }}.energy" class="highlight-warning"><i class="fas fa-bolt"></i> +@{{ {!! $reward !!}.energy | number }}</span>
    <span v-if="{{ $reward }}.experience"><i class="fas fa-flask"></i> +@{{ {!! $reward !!}.experience | number }}</span>
    <span v-if="{{ $reward }}.solarion" class="highlight-success" title="{{ __('messages.solarion.name') }}"><i class="fas fa-sun"></i> +@{{ {!! $reward !!}.solarion }}</span>
</span>
