{{-- PDF d'une facture. PdfController::facturePdf ($f). --}}
@extends('pdf._base')
@section('cartouche')<h2>FACTURE</h2>N° <b>{{ $f->numero }}</b><br>Date : {{ $f->date->format('d/m/Y') }}<br>Échéance : {{ $f->echeance->format('d/m/Y') }} @include('pdf._client', ['t' => $f->tiers])@endsection
@section('corps')
@if ($f->annulee)<div class="annule">FACTURE ANNULÉE</div>@endif
@if ($f->projet)<p style="margin-top:16px">Projet : <b>{{ $f->projet->nom }}</b></p>@endif
<table class="lignes">
  <tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr>
  @foreach ($f->lignes as $l)<tr><td>{{ $l->designation }}</td><td class="n">{{ fmt($l->quantite) }}</td><td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->quantite * $l->prix) }}</td></tr>@endforeach
</table>
@php $ht = $f->lignes->sum(fn ($l) => $l->quantite * $l->prix); @endphp
<table class="totaux">
  @if ($f->taxe_pct > 0)<tr><td>Hors taxe</td><td class="n">{{ fmt($ht, $f->devise) }}</td></tr><tr><td>Taxe {{ fmt($f->taxe_pct) }} %</td><td class="n">{{ fmt($f->total - $ht, $f->devise) }}</td></tr>@endif
  <tr class="fort"><td>Total</td><td class="n">{{ fmt($f->total, $f->devise) }}</td></tr>
  @if ($f->paye() > 0)<tr><td>Déjà réglé</td><td class="n">{{ fmt($f->paye(), $f->devise) }}</td></tr><tr class="fort"><td>Reste à payer</td><td class="n">{{ fmt($f->reste(), $f->devise) }}</td></tr>@endif
</table>
@endsection
