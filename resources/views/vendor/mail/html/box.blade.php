@props(['image' => null, 'title' => null, 'text' => null])
<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#10253d">
<tr>
@if ($image)
<td class="panel-image" width="84" valign="top"><img src="{{ App\Game\NewsManager::image($image) }}" width="72" height="72" alt=""></td>
@endif
<td class="panel-content" valign="middle">
@if ($title)
<strong>{!! App\Mail\Letter::format($title) !!}</strong>
@endif
@if ($text)
<p>{!! App\Mail\Letter::format($text) !!}</p>
@endif
</td>
</tr>
</table>

