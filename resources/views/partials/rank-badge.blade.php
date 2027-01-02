{{-- Who belongs to the team, the variable is the expression with the rank. --}}
@foreach (['owner', 'admin', 'moderator'] as $rank)
    <span v-if="{{ $role }} === '{{ $rank }}'" class="rank-badge is-{{ $rank }}"><i></i>{{ __("messages.team.{$rank}") }}</span>
@endforeach
