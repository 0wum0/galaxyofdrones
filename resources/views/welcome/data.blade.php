{{-- What the search engines need to know, in their own format. --}}
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $data], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
