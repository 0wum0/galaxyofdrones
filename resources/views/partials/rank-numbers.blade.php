{{-- The numbers beside the value of the ranking. --}}
@if ($board === 'pvp')
    <span class="highlight-success"><i class="fas fa-trophy"></i> @{{ user.winning_battle_count | number }}</span>
    <span class="highlight-danger"><i class="fas fa-skull"></i> @{{ user.losing_battle_count | number }}</span>
    <span v-if="user.win_rate !== null">@{{ user.win_rate }} %</span>
@else
    <span title="{{ __('messages.rank.axes.mission') }}"><i class="fas fa-clipboard-check"></i> @{{ user.mission_count | number }}</span>
    <span title="{{ __('messages.rank.axes.expedition') }}"><i class="fas fa-compass"></i> @{{ user.expedition_count | number }}</span>
    @if ($board !== 'planet') <span title="{{ __('messages.rank.axes.planet') }}"><i class="fas fa-globe-americas"></i> @{{ user.planet_count | number }}</span> @endif
    <span title="{{ __('messages.rank.won') }}"><i class="fas fa-trophy"></i> @{{ user.winning_battle_count | number }}</span>
@endif
