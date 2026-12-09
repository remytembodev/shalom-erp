{{-- Échéancier : créances clients par ancienneté et dettes fournisseurs. TresorerieController::echeancier. --}}
@extends('layouts.app')
@section('titre', 'Échéancier')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Échéancier</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('tresorerie', 'w'); @endphp
<div class="entete"><div><h1>Échéancier</h1><p>Créances clients et dettes fournisseurs à venir ou en retard</p></div></div>
@include('tresorerie._onglets')
<div class="grille">
  @foreach ($anciennete as $tranche => $montant)
  <div class="carte"><div class="etiquette">Créances — {{ $tranche }}</div><div class="chiffre">{{ fmt($montant) }} <small>USD</small></div></div>
  @endforeach
</div>
<div class="carte defile">
  <h2>Créances clients (factures non soldées)</h2>
  <table><tr><th>Facture</th><th>Client</th><th>Échéance</th><th class="n">Reste à payer</th><th>État</th></tr>
  @forelse ($factures as $f)
  @php $j = (int) $f->echeance->diffInDays(today(), false); @endphp
  <tr><td><a href="/factures/{{ $f->id }}">{{ $f->numero }}</a></td><td>{{ $f->tiers->nom }}</td><td>{{ jour($f->echeance) }}</td><td class="n">{{ fmt($f->reste(), $f->devise) }}</td>
    <td>@if ($j > 0)<span class="badge danger">En retard de {{ $j }} j</span>@elseif ($j >= -7)<span class="badge alerte">Échéance dans {{ -$j }} j</span>@else<span class="badge">À venir</span>@endif</td></tr>
  @empty <tr><td colspan="5" class="note">Aucune créance en cours.</td></tr>
  @endforelse</table>
</div>
<div class="carte defile">
  <h2>Dettes fournisseurs</h2>
  <table><tr><th>Fournisseur</th><th>Libellé</th><th>Échéance</th><th class="n">Montant</th><th></th></tr>
  @forelse ($dettes as $d)
  <tr><td>{{ $d->tiers?->nom ?? '—' }}</td><td>{{ $d->libelle }}</td>
    <td>{{ jour($d->echeance) }} @if ($d->echeance->lt(today()))<span class="badge danger">En retard</span>@elseif ($d->echeance->lte(today()->addDays(7)))<span class="badge alerte">Proche</span>@endif</td>
    <td class="n">{{ fmt($d->montant, $d->devise) }}</td>
    <td>@if ($ecrire)<form class="ligne" method="post" action="/tresorerie/dettes/{{ $d->id }}/payer" data-confirmer="Payer cette dette ?">@csrf
      <select name="compte_id" style="width:auto" aria-label="Compte de paiement">@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</select><button class="btn clair petit">Payer</button></form>@endif</td></tr>
  @empty <tr><td colspan="5" class="note">Aucune dette fournisseur en cours.</td></tr>
  @endforelse</table>
  @if ($ecrire)
  <details style="margin-top:12px"><summary>Enregistrer une dette fournisseur</summary>
    <form method="post" action="/tresorerie/dettes">@csrf
      <div class="champs">
        <label>Fournisseur<select name="tiers_id"><option value="">—</option>@foreach ($fournisseurs as $t)<option value="{{ $t->id }}">{{ $t->nom }}</option>@endforeach</select></label>
        <label>Libellé<input name="libelle" required placeholder="Ex. : Loyer du bureau"></label>
        <label>Montant<input name="montant" inputmode="decimal" required placeholder="0,00"></label>
        <label>Devise<select name="devise"><option>USD</option><option>CDF</option></select></label>
        <label>Échéance<input type="date" name="echeance" required></label>
        <label>Projet<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}">{{ $p->nom }}</option>@endforeach</select></label>
      </div><p><button class="btn clair">Enregistrer</button></p>
      <p class="note">Les fournisseurs se créent dans Prospects et clients, avec le type « Fournisseur ».</p>
    </form></details>
  @endif
</div>
@endsection
