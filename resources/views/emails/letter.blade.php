<x-mail::message :image="$image">
<x-mail::heading :text="$title" :kicker="$kicker" />

@foreach ($lines as $line)
<x-mail::text :text="$line" />

@endforeach
@foreach ($boxes as [$picture, $heading, $text])
<x-mail::box :image="$picture" :title="$heading" :text="$text" />

@endforeach
@if ($button)
<x-mail::button :url="$button[1]">{{ $button[0] }}</x-mail::button>

@endif
@foreach ($outro as $line)
<x-mail::text :text="$line" />

@endforeach
@if ($notes)
<x-slot:subcopy>
@foreach ($notes as $note)
<x-mail::text :text="$note" />

@endforeach
</x-slot:subcopy>
@endif
</x-mail::message>
