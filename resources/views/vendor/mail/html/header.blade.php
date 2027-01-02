@props(['url'])
<tr>
<td class="header" align="center" bgcolor="#03060d">
<a href="{{ $url }}"><img src="{{ url('images/logo.png') }}?v=2" class="logo" width="216" height="90" alt="{{ $slot }}"></a>
</td>
</tr>
