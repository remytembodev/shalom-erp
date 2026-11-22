{{-- Fiche d'une facture : lignes, paiements, encaissement, envoi par e-mail. FactureController::show ($f). --}}
@extends('layouts.app')
@section('titre', 'Facture '.$f->numero)
@section('contenu')
@php $ecrire = auth()->user()->peut('tresorerie', 'w'); $ht = $f->lignes->sum(fn ($l) => $l->quantite * $l->prix); @endphp
<div class="entete no-print">
  <div><h1>Facture {{ $f->numero }} <span class="badge {{ $f->statut() === 'Payée' ? 'ok' : ($f->enRetard() ? 'danger' : 'alerte') }}">{{ $f->statut() }}{{ $f->enRetard() ? ' · en retard' : '' }}</span></h1>
    <p>@if ($f->projet)Projet : <a href="/projets/{{ $f->projet_id }}">{{ $f->projet->nom }}</a> · @endif Reste à payer : <b>{{ fmt($f->reste(), $f->devise) }}</b></p></div>
  <div class="actions">
    @if (session('recu'))<a class="btn clair" href="/recus/{{ session('recu') }}/pdf" target="_blank">Reçu PDF</a>@endif
    {{-- Annuler ou rétablir une facture : administrateur seulement --}}
    @if (auth()->user()->estAdmin() && ! $f->annulee && $f->paye() == 0)<form method="post" action="/factures/{{ $f->id }}/annuler" data-confirmer="La facture restera visible, marquée annulée ; vous pourrez la rétablir.">@csrf<button class="btn danger">Annuler la facture</button></form>@endif
    @if (auth()->user()->estAdmin() && $f->annulee)<form method="post" action="/factures/{{ $f->id }}/retablir" data-confirmer="La facture redevient due par le client.">@csrf<button class="btn clair">Rétablir la facture</button></form>@endif
    <a class="btn clair" href="/factures/{{ $f->id }}/pdf" target="_blank"><x-icone nom="telecharger" taille="18" />Télécharger le PDF</a>
  </div>
</div>
@if ($ecrire && ! $f->annulee)
<div class="carte no-print"><details><summary>Envoyer la facture au client par e-mail</summary>
  <form method="post" action="/factures/{{ $f->id }}/envoyer">@csrf
    <div class="champs"><label>Adresse e-mail du client<input type="email" name="email" value="{{ $f->tiers->email }}" required placeholder="client@exemple.cd"></label>
    <label class="large">Message (facultatif, un texte standard est utilisé sinon)<textarea name="message" rows="3"></textarea></label></div>
    <p><button class="btn">Envoyer avec le PDF</button></p></form></details></div>
@endif
@if ($ecrire && $f->reste() > 0)
<div class="carte no-print">
  <h2>Enregistrer un paiement</h2>
  <form class="ligne" method="post" action="/factures/{{ $f->id }}/paiements">@csrf
    <label>Montant ({{ $f->devise }})<input name="montant" value="{{ $f->reste() }}" inputmode="decimal" required placeholder="0,00"></label>
    <label>Compte d'encaissement<select name="compte_id" required>@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
    <label class="etroit">Date<input type="date" name="date" value="{{ today()->toDateString() }}" required></label>
    <label>Mode<select name="mode"><option value="">—</option>@foreach (\App\Models\Operation::MODES as $m)<option>{{ $m }}</option>@endforeach</select></label>
    <button class="btn or">Encaisser</button>
  </form>
  <p class="note">Paiement partiel possible.</p>
</div>
@endif
<div class="papier">
  <div class="haut">@include('_entreprise')
    <div style="text-align:right"><h2>FACTURE {{ $f->numero }}</h2>Date : {{ jour($f->date) }}<br>Échéance : {{ jour($f->echeance) }}<br><br><b>{{ $f->tiers->nom }}</b><br>{{ $f->tiers->contact }}<br>{{ $f->tiers->adresse }}<br>{{ $f->tiers->telephone }}</div></div>
  @if ($f->annulee)<div class="message danger">FACTURE ANNULÉE</div>@endif
  <table>
    <tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr>
    @foreach ($f->lignes as $l)<tr><td>{{ $l->designation }}</td><td class="n">{{ fmt($l->quantite) }}</td><td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->quantite * $l->prix) }}</td></tr>@endforeach
    <tfoot>
      @if ($f->taxe_pct > 0)<tr><td colspan="3" class="n">Hors taxe</td><td class="n">{{ fmt($ht, $f->devise) }}</td></tr><tr><td colspan="3" class="n">Taxe {{ fmt($f->taxe_pct) }} %</td><td class="n">{{ fmt($f->total - $ht, $f->devise) }}</td></tr>@endif
      <tr><td colspan="3" class="n">Total</td><td class="n">{{ fmt($f->total, $f->devise) }}</td></tr>
      <tr><td colspan="3" class="n">Déjà payé</td><td class="n">{{ fmt($f->paye(), $f->devise) }}</td></tr>
      <tr><td colspan="3" class="n">Reste à payer</td><td class="n">{{ fmt($f->reste(), $f->devise) }}</td></tr>
    </tfoot>
  </table>
  @if ($paiements->isNotEmpty())
  <h3>Paiements reçus</h3>
  <table>@foreach ($paiements as $p)<tr><td>{{ jour($p->date) }}</td><td>{{ $p->mode }}</td><td>{{ $p->compte->nom }}</td><td class="n">{{ fmt($p->montant_facture, $f->devise) }}</td><td class="no-print"><a href="/recus/{{ $p->id }}/pdf" target="_blank">Reçu PDF</a></td></tr>@endforeach</table>
  @endif
  <p class="note" style="margin-top:24px;white-space:pre-line">{{ \App\Support\Erp::param('mentions') }}</p>
</div>
@endsection
