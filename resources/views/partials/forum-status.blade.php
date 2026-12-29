@foreach (App\Models\ForumTopic::STATUSES as $name)
    <span v-if="{{ $status }} === '{{ $name }}'" class="badge badge-status is-{{ $name }}">{{ __("messages.forum.statuses.{$name}") }}</span>
@endforeach
