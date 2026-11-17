{{-- Gabarit commun des PDF (dompdf) : bandeau, pied de page avec les mentions de l'entreprise. --}}
<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8">
<style>
  @page { margin: 28px 34px 60px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #0B1F3A; }
  h1 { font-size: 17px; margin: 0; color: #0B1F3A; } h2 { font-size: 15px; margin: 0 0 4px; } h3 { font-size: 12px; margin: 16px 0 6px; color: #0B1F3A; }
  .entete td { vertical-align: top; } .doux { color: #475467; }
  .bandeau { background: #0B1F3A; border-bottom: 4px solid #F28705; margin: -28px -34px 18px; padding: 16px 34px; }
  .bandeau td { vertical-align: middle; color: #C9D3E1; font-size: 9.5px; }
  table.lignes { width: 100%; border-collapse: collapse; margin-top: 14px; }
  table.lignes th { background: #0B1F3A; color: #fff; text-align: left; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; }
  table.lignes td { padding: 6px 8px; border-bottom: 1px solid #E5E5E5; }
  .n { text-align: right; white-space: nowrap; }
  table.totaux { margin-left: auto; margin-top: 8px; border-collapse: collapse; }
  table.totaux td { padding: 4px 8px; } table.totaux tr.fort td { font-weight: bold; font-size: 12px; border-top: 2px solid #F28705; }
  .cadre { border: 1px solid #E5E5E5; padding: 10px 12px; }
  .annule { color: #b3261e; font-size: 16px; font-weight: bold; border: 2px solid #b3261e; padding: 6px; text-align: center; margin: 10px 0; }
  .pied { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 8.5px; color: #475467; border-top: 1px solid #E5E5E5; padding-top: 5px; }
  dl { margin: 0; } dt { float: left; width: 150px; color: #475467; } dd { margin: 0 0 3px 155px; }
</style></head>
<body>
@php $e = \App\Support\Erp::params(); @endphp
<div class="pied">{{ $e['entreprise'] }}@if ($e['adresse']) — {{ $e['adresse'] }}@endif @if ($e['telephone']) — Tél. {{ $e['telephone'] }}@endif @if ($e['email']) — {{ $e['email'] }}@endif
  @if ($e['mentions'])<br>{!! nl2br(e($e['mentions'])) !!}@endif</div>
<div class="bandeau"><table width="100%"><tr>
  <td><img src="{{ public_path('img/logo.png') }}" style="height: 54px"></td>
  <td style="text-align: right">{{ $e['adresse'] }}@if ($e['telephone'])<br>Tél. {{ $e['telephone'] }}@endif @if ($e['email'])<br>{{ $e['email'] }}@endif</td>
</tr></table></div>
<table class="entete" width="100%"><tr>
  <td width="55%"></td>
  <td width="45%" style="text-align:right">@yield('cartouche')</td>
</tr></table>
@yield('corps')
</body></html>
