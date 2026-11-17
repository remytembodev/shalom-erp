{{-- Reçu d'un paiement (version écran). FactureController::recu ($op). --}}
@extends('layouts.app')
@section('titre', 'Reçu n° '.$op->id)
@section('contenu')
<div class="entete no-print"><div><h1>Reçu de paiement</h1></div><div class="actions"><a class="btn clair" href="/factures/{{ $f->id }}">Retour à la facture</a><a class="btn" href="/recus/{{ $op->id }}/pdf" target="_blank">Télécharger le PDF</a></div></div>
<div class="papier">
  <div class="haut">@include('_entreprise')<div style="text-align:right"><h2>REÇU N° {{ $op->id }}</h2>Date : {{ jour($op->date) }}</div></div>
  <p>Reçu de <b>{{ $f->tiers->nom }}</b> la somme de <b>{{ fmt($op->montant_facture, $f->devise) }}</b>@if ($op->compte->devise !== $f->devise) (soit {{ fmt($op->montant, $op->compte->devise) }})@endif{{ $op->mode ? ', par '.mb_strtolower($op->mode) : '' }}, en règlement de la facture <b>{{ $f->numero }}</b>.</p>
  <dl><dt>Total de la facture</dt><dd>{{ fmt($f->total, $f->devise) }}</dd><dt>Total payé à ce jour</dt><dd>{{ fmt($f->paye(), $f->devise) }}</dd><dt>Reste à payer</dt><dd>{{ fmt($f->reste(), $f->devise) }}</dd></dl>
  <p style="margin-top:40px">Encaissé par : {{ $op->user?->name }}<br><br>Signature et cachet :</p>
</div>
@endsection
