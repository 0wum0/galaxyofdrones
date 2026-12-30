@foreach (App\Game\AnnouncementManager::BADGES as $badge)
    <em v-if="entry.badge === '{{ $badge }}'" class="announcement-badge">{{ __("messages.updates.badges.{$badge}") }}</em>
@endforeach
