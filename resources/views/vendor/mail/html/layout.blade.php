<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ setting('title') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<style>
:root {
color-scheme: dark;
supported-color-schemes: dark;
}

@media only screen and (max-width: 620px) {
.inner-body,
.footer {
width: 100% !important;
}

.content-cell {
padding: 8px 20px 24px !important;
}

h1 {
font-size: 23px !important;
}

.button {
display: block !important;
}

.action table {
width: 100% !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body bgcolor="#03060d">

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#03060d">
<tr>
<td align="center" bgcolor="#03060d">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" align="center" bgcolor="#03060d">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#0b1626">
{!! $banner ?? '' !!}
<!-- Body content -->
<tr>
<td class="content-cell" bgcolor="#0b1626">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
