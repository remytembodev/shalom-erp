{{-- PDF d'un avoir (note de crédit) sur une facture. PdfController::avoirPdf ($a). --}}
@extends('pdf._base')
@php $f = $a->facture; @endphp
@section('cartouche')<h2>AVOIR</h2>N° <b>{{ $a->numero }}</b><br>Date : {{ $a->date->format('d/m/Y') }}<br>Sur la facture <b>{{ $f->numero }}</b> du {{ $f->date->format('d/m/Y') }} @include('pdf._client', ['t' => $f->tiers])@endsection
@section('corps')
@if ($a->annule)<div class="annule">AVOIR ANNULÉ</div>@endif
<table class="lignes">
  <tr><th>Objet</th><th class="n">Montant</th></tr>
  <tr><td>{{ $a->motif }}</td><td class="n">{{ fmt($a->montant, $f->devise) }}</td></tr>
</table>
<table class="totaux">
  <tr><td>Montant de la facture {{ $f->numero }}</td><td class="n">{{ fmt($f->total, $f->devise) }}</td></tr>
  <tr class="fort"><td>Montant de cet avoir</td><td class="n">− {{ fmt($a->montant, $f->devise) }}</td></tr>
</table>
<p style="margin-top:18px" class="doux">Cet avoir réduit d'autant le montant dû au titre de la facture {{ $f->numero }}. Il ne constitue pas une facture.</p>
@endsection
