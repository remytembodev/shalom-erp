{{-- Fiche d'une facture : lignes, paiements, avoirs, encaissement, remboursement du trop-perçu, envoi par e-mail. FactureController::show ($f). --}}
@extends('layouts.app')
@section('titre', 'Facture '.$f->numero)
@section('contenu')
@section('fil')<a href="/factures">Factures clients</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $f->numero }}</span>@endsection
@php
  $ecrire = auth()->user()->peut('tresorerie', 'w'); $admin = auth()->user()->estAdmin();
  $ht = $f->lignes->sum(fn ($l) => $l->quantite * $l->prix);
  $ton = match (true) { $f->annulee => 'danger', $f->enRetard() => 'danger', $f->statut() === 'Payée' => 'ok', $f->statut() === 'Soldée par avoir' => 'info', default => 'alerte' };
  $avoirsValides = $f->avoirs->where('annule', false);
@endphp
<div class="entete no-print">
  <div><h1>Facture {{ $f->numero }} <span class="badge {{ $ton }}">{{ $f->statut() }}{{ $f->enRetard() ? ' · en retard' : '' }}</span></h1>
    <p>@if ($f->projet)Projet : <a href="/projets/{{ $f->projet_id }}">{{ $f->projet->nom }}</a> · @endif Reste à payer : <b>{{ fmt($f->reste(), $f->devise) }}</b>
      @if ($f->tropPercu() > 0) · <b style="color:var(--danger, #b3261e)">trop-perçu à rembourser : {{ fmt($f->tropPercu(), $f->devise) }}</b>@endif</p></div>
  <div class="actions">
    @if (session('recu'))<a class="btn clair" href="/recus/{{ session('recu') }}/pdf" target="_blank">Reçu PDF</a>@endif
    {{-- Annuler ou rétablir une facture : administrateur seulement --}}
    @if (session('avoir'))<a class="btn clair" href="/avoirs/{{ session('avoir') }}/pdf" target="_blank">Avoir PDF</a>@endif
    @if ($ecrire && ! $f->annulee && $f->net() > 0)<button type="button" class="btn clair" data-ouvrir="avoir">Émettre un avoir</button>@endif
    @if ($admin && ! $f->annulee && $f->paye() <= 0)<button type="button" class="btn danger" data-ouvrir="annuler-facture">Annuler la facture</button>@endif
    @if ($admin && $f->annulee)<form method="post" action="/factures/{{ $f->id }}/retablir" data-confirmer="La facture redevient due par le client.">@csrf<button class="btn clair">Rétablir la facture</button></form>@endif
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
@if ($f->annulee)
<div class="message danger no-print" role="status"><x-icone nom="alerte" taille="18" /><div><b>Facture annulée.</b>@if ($f->motif_annulation) Motif : {{ $f->motif_annulation }}@endif</div></div>
@endif
@if ($ecrire && $f->tropPercu() > 0)
<div class="carte no-print">
  <h2>Rembourser le trop-perçu</h2>
  <p class="note">Le client a payé {{ fmt($f->paye(), $f->devise) }} pour un montant dû de {{ fmt($f->net(), $f->devise) }} après avoir. Le remboursement sort de la caisse et est rattaché à la facture.</p>
  <form class="ligne" method="post" action="/factures/{{ $f->id }}/remboursements">@csrf
    <label>Montant ({{ $f->devise }})<input name="montant" value="{{ $f->tropPercu() }}" inputmode="decimal" required></label>
    <label>Compte<select name="compte_id" required>@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
    <label class="etroit">Date<input type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
    <label>Mode<select name="mode"><option value="">—</option>@foreach (\App\Models\Operation::MODES as $m)<option>{{ $m }}</option>@endforeach</select></label>
    <button class="btn">Rembourser</button>
  </form>
</div>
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
      @if ($f->montant_avoirs > 0)<tr><td colspan="3" class="n">Avoirs ({{ $avoirsValides->pluck('numero')->join(', ') }})</td><td class="n">− {{ fmt($f->montant_avoirs, $f->devise) }}</td></tr>@endif
      <tr><td colspan="3" class="n">Déjà payé</td><td class="n">{{ fmt($f->paye(), $f->devise) }}</td></tr>
      <tr><td colspan="3" class="n">Reste à payer</td><td class="n">{{ fmt($f->reste(), $f->devise) }}</td></tr>
    </tfoot>
  </table>
  @if ($paiements->isNotEmpty())
  <h3>Paiements reçus</h3>
  <table>@foreach ($paiements as $p)<tr><td>{{ jour($p->date) }}</td><td>{{ $p->montant_facture < 0 ? 'Remboursement' : $p->mode }}</td><td>{{ $p->compte->nom }}</td><td class="n">{{ fmt($p->montant_facture, $f->devise) }}</td><td class="no-print">@if ($p->montant_facture > 0)<a href="/recus/{{ $p->id }}/pdf" target="_blank">Reçu PDF</a>@endif</td></tr>@endforeach</table>
  @endif
  @if ($f->avoirs->isNotEmpty())
  <h3>Avoirs</h3>
  <table>@foreach ($f->avoirs as $a)<tr @if ($a->annule) style="text-decoration:line-through;opacity:.6" @endif>
    <td><b>{{ $a->numero }}</b></td><td>{{ jour($a->date) }}</td><td>{{ $a->motif }}@if ($a->annule)<div class="note" style="text-decoration:none">Annulé : {{ $a->motif_annulation }}</div>@endif</td>
    <td class="n">− {{ fmt($a->montant, $f->devise) }}</td>
    <td class="no-print" style="white-space:nowrap"><a href="/avoirs/{{ $a->id }}/pdf" target="_blank">PDF</a>
      @if ($admin && ! $a->annule)<details class="deroulant" style="display:inline-block;margin-left:10px"><summary class="lien-discret" style="display:inline;margin:0;min-height:0;font-weight:400;color:var(--danger)">Annuler</summary><div class="deroulant-panneau">
        <form method="post" action="/avoirs/{{ $a->id }}/annuler">@csrf<label>Motif de l'annulation<input name="motif" maxlength="250" required placeholder="Ex. : avoir émis par erreur"></label>
          <p class="note">La facture redevient due de {{ fmt($a->montant, $f->devise) }}.</p><button class="btn danger petit">Annuler l'avoir</button></form></div></details>@endif</td>
  </tr>@endforeach</table>
  @endif
  <p class="note" style="margin-top:24px;white-space:pre-line">{{ \App\Support\Erp::param('mentions') }}</p>
</div>
@if ($ecrire && ! $f->annulee && $f->net() > 0)
<x-panneau id="avoir" titre="Émettre un avoir sur {{ $f->numero }}">
  <form method="post" action="/factures/{{ $f->id }}/avoirs">@csrf<input type="hidden" name="_panneau" value="avoir">
    <div class="champs-panneau">
      <p class="note" style="margin:0">Un avoir réduit le montant dû sans modifier la facture d'origine (remise accordée après coup, prestation non rendue, erreur de prix). Il reçoit son propre numéro et se remet au client en PDF.@if ($f->paye() > 0) Si le client a déjà payé plus que le nouveau montant, vous pourrez lui rembourser la différence.@endif</p>
      <div class="champs">
        <label>Montant ({{ $f->devise }}, max. {{ fmt($f->net()) }})<input name="montant" value="{{ old('montant') }}" inputmode="decimal" required placeholder="0,00"></label>
        <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" min="{{ $f->date->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
      </div>
      <label>Motif (figure sur l'avoir)<input name="motif" value="{{ old('motif') }}" maxlength="250" required placeholder="Ex. : remise commerciale accordée, 2 jours non prestés"></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Fermer</button><button class="btn or">Émettre l'avoir</button></div>
  </form>
</x-panneau>
@endif
@if ($admin && ! $f->annulee && $f->paye() <= 0)
<x-panneau id="annuler-facture" titre="Annuler la facture {{ $f->numero }}">
  <form method="post" action="/factures/{{ $f->id }}/annuler">@csrf<input type="hidden" name="_panneau" value="annuler-facture">
    <div class="champs-panneau">
      <p class="note" style="margin:0">La facture reste visible avec son numéro, marquée annulée, et le motif est conservé au journal. Vous pourrez la rétablir. Pour réduire une facture sans l'annuler, émettez plutôt un avoir.</p>
      <label>Motif de l'annulation<textarea name="motif" rows="3" maxlength="250" required placeholder="Ex. : facture émise en double, client erroné">{{ old('motif') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Fermer</button><button class="btn danger">Annuler la facture</button></div>
  </form>
</x-panneau>
@endif
@endsection
