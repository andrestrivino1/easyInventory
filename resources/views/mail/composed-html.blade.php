<!doctype html>
<html>
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #222; line-height: 1.45;">
{!! $logoPath && $logoUrl ? str_replace($logoUrl, $message->embed($logoPath), $html) : $html !!}
</body>
</html>
