@props(['image', 'url'])
<tr>
<td class="banner" bgcolor="#0b1626">
<a href="{{ $url }}"><img src="{{ App\Mail\Letter::image($image) }}" width="600" alt=""></a>
</td>
</tr>
