<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"></head>
<body style="margin:0;background:#f4f6f5;font-family:Arial,Helvetica,sans-serif;color:#1c2a27">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f5;padding:20px 0"><tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border:1px solid #dfe5e3;border-radius:8px">
  <tr><td style="background:#0a3f35;color:#fff;padding:14px 20px;font-weight:bold;border-radius:8px 8px 0 0">{{ \App\Support\Erp::param('entreprise') }}</td></tr>
  <tr><td style="padding:20px">
    <h1 style="font-size:18px;margin:0 0 12px">{{ $sujet }}</h1>
    <p style="margin:0 0 14px;line-height:1.5">{{ $intro }}</p>
    @foreach ($blocs as $titre => $lignes)
      <h2 style="font-size:14px;margin:16px 0 6px;color:#0f5c4d">{{ $titre }}</h2>
      <ul style="margin:0;padding-left:18px;line-height:1.5">@foreach ($lignes as $l)<li>{{ $l }}</li>@endforeach</ul>
    @endforeach
    @if ($lien)<p style="margin:22px 0 4px"><a href="{{ $lien }}" style="background:#0f5c4d;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none;font-weight:bold">{{ $texteLien ?? "Ouvrir l'ERP" }}</a></p>@endif
  </td></tr>
  <tr><td style="padding:12px 20px;color:#5d6e6a;font-size:12px;border-top:1px solid #dfe5e3">Message automatique. Pour ne plus recevoir ces e-mails : « Ma sécurité » dans l'ERP.</td></tr>
</table></td></tr></table>
</body></html>
