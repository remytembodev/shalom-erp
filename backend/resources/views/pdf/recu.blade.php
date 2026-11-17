{{-- PDF du reçu d'un paiement (A5). PdfController::recu ($op, $f). --}}
@extends('pdf._base')
@section('cartouche')<h2>REÇU</h2>N° <b>{{ $op->id }}</b><br>Date : {{ $op->date->format('d/m/Y') }}@endsection
@section('corps')
<div class="cadre" style="margin-top:24px;font-size:12px;line-height:1.6">
  Reçu de <b>{{ $f->tiers->nom }}</b> la somme de <b>{{ fmt($op->montant_facture, $f->devise) }}</b>@if ($op->compte->devise !== $f->devise) (soit {{ fmt($op->montant, $op->compte->devise) }})@endif{{ $op->mode ? ', par '.mb_strtolower($op->mode) : '' }},
  en règlement de la facture <b>{{ $f->numero }}</b>.
</div>
<table class="totaux" style="margin-top:14px">
  <tr><td>Total de la facture</td><td class="n">{{ fmt($f->total, $f->devise) }}</td></tr>
  <tr><td>Total réglé à ce jour</td><td class="n">{{ fmt($f->paye(), $f->devise) }}</td></tr>
  <tr class="fort"><td>Reste à payer</td><td class="n">{{ fmt($f->reste(), $f->devise) }}</td></tr>
</table>
<p style="margin-top:40px">Encaissé par : {{ $op->user?->name }}</p>
<p style="margin-top:30px">Signature et cachet :</p>
@endsection
