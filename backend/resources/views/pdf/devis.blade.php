{{-- PDF d'un devis. PdfController::devisPdf ($d). --}}
@extends('pdf._base')
@section('cartouche')<h2>DEVIS</h2>N° <b>{{ $d->numero }}</b><br>Date : {{ $d->date->format('d/m/Y') }}<br>Valable 30 jours @include('pdf._client', ['t' => $d->tiers])@endsection
@section('corps')
@if ($d->opportunite)<p style="margin-top:16px">Objet : <b>{{ $d->opportunite->titre }}</b></p>@endif
<table class="lignes">
  <tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr>
  @foreach ($d->lignes as $l)<tr><td>{{ $l->designation }}</td><td class="n">{{ fmt($l->quantite) }}</td><td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->quantite * $l->prix) }}</td></tr>@endforeach
</table>
@php $st = $d->sousTotal(); $apres = round($st * (1 - $d->remise_pct / 100), 2); @endphp
<table class="totaux">
  <tr><td>Sous-total</td><td class="n">{{ fmt($st, $d->devise) }}</td></tr>
  @if ($d->remise_pct > 0)<tr><td>Remise {{ fmt($d->remise_pct) }} %</td><td class="n">− {{ fmt($st - $apres, $d->devise) }}</td></tr>@endif
  @if ($d->taxe_pct > 0)<tr><td>Taxe {{ fmt($d->taxe_pct) }} %</td><td class="n">{{ fmt($d->total - $apres, $d->devise) }}</td></tr>@endif
  <tr class="fort"><td>Total</td><td class="n">{{ fmt($d->total, $d->devise) }}</td></tr>
</table>
<p style="margin-top:40px">Bon pour accord (date, nom et signature du client) :</p>
@endsection
