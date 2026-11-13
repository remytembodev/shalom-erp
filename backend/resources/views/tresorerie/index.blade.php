@extends('layouts.app')
@section('titre', 'Comptes et soldes')
@section('contenu')
@php $ecrire = auth()->user()->peut('tresorerie', 'w'); $total = $comptes->sum(fn ($c) => \App\Support\Erp::versUsd($c->solde(), $c->devise)); @endphp
<div class="entete">
  <div><h1>Comptes et soldes</h1><p>Total consolidé : <b>{{ fmt($total, 'USD') }}</b> · Taux appliqué : 1 USD = {{ fmt($taux) }} CDF @if ($tauxSaisi)(saisi le {{ jour($tauxSaisi->date) }})@else (taux par défaut)@endif</p></div>
</div>
<div class="grille">
  @forelse ($comptes as $c)
  <div class="carte"><div class="etiquette">{{ \App\Models\Compte::TYPES[$c->type] }}</div><b>{{ $c->nom }}</b>
    <div class="chiffre">{{ fmt($c->solde()) }} <small>{{ $c->devise }}</small></div>
    @if ($c->sousSeuil())<span class="badge danger">Sous le seuil de {{ fmt($c->seuil, $c->devise) }}</span>@endif
    <div><a href="/tresorerie/operations?compte={{ $c->id }}">Voir le relevé</a></div></div>
  @empty <div class="carte"><p class="note">Aucun compte. Créez vos caisses, comptes bancaires et comptes mobile money ci-dessous.</p></div>
  @endforelse
</div>
@if ($ecrire)
<div class="deux">
  <div class="carte">
    <h2>Nouvelle opération</h2>
    <form method="post" action="/tresorerie/operations" enctype="multipart/form-data">@csrf
      <div class="champs">
        <label>Sens<select name="sens"><option value="entree" @selected(old('sens') === 'entree')>Encaissement</option><option value="sortie" @selected(old('sens') === 'sortie')>Décaissement</option></select></label>
        <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <label>Compte<select name="compte_id" required>@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(old('compte_id') == $c->id)>{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
        <label>Montant (devise du compte)<input name="montant" value="{{ old('montant') }}" inputmode="decimal" required></label>
        <label>Catégorie<select name="categorie_id" required>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('categorie_id') == $c->id)>{{ $c->sens === 'recette' ? 'Recette' : 'Dépense' }} — {{ $c->nom }}</option>@endforeach</select></label>
        <label>Mode de paiement<select name="mode"><option value="">—</option>@foreach (\App\Models\Operation::MODES as $m)<option @selected(old('mode') === $m)>{{ $m }}</option>@endforeach</select></label>
        <label>Tiers<select name="tiers_id"><option value="">—</option>@foreach ($tiersListe as $t)<option value="{{ $t->id }}" @selected(old('tiers_id') == $t->id)>{{ $t->nom }}</option>@endforeach</select></label>
        <label>Projet concerné<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected(old('projet_id') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <label>Poste budgétaire du projet<select name="poste"><option value="">—</option>@foreach (\App\Models\Projet::POSTES as $po)<option @selected(old('poste') === $po)>{{ $po }}</option>@endforeach</select></label>
        <label class="large">Libellé<input name="libelle" value="{{ old('libelle') }}" required></label>
        <label class="large">Justificatif (PDF ou photo)<input type="file" name="justificatif" accept=".pdf,image/*"></label>
      </div>
      <p><button class="btn or">Enregistrer l'opération</button></p>
      <p class="note">Une dépense supérieure à {{ fmt(\App\Support\Erp::param('seuil_validation_usd'), 'USD') }} doit passer par une <a href="/demandes">demande de dépense</a> approuvée par la direction.</p>
    </form>
  </div>
  <div>
    <div class="carte">
      <h2>Transfert entre comptes</h2>
      <form method="post" action="/tresorerie/transferts">@csrf
        <div class="champs">
          <label>Du compte<select name="de_id">@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
          <label>Vers le compte<select name="vers_id">@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
          <label>Montant sorti<input name="montant" inputmode="decimal" required></label>
          <label>Montant reçu (si change)<input name="montant_recu" inputmode="decimal" placeholder="Calculé au taux du jour"></label>
          <label>Date<input type="date" name="date" value="{{ today()->toDateString() }}" required></label>
          <label>Libellé<input name="libelle"></label>
        </div><p><button class="btn clair">Transférer</button></p>
      </form>
    </div>
    <div class="carte">
      <h2>Taux de change du jour</h2>
      <form class="ligne" method="post" action="/tresorerie/taux">@csrf
        <label class="etroit">Date<input type="date" name="date" value="{{ today()->toDateString() }}" required></label>
        <label>1 USD = … CDF<input name="usd_cdf" value="{{ $taux }}" inputmode="decimal" required></label><button class="btn clair">Enregistrer</button>
      </form>
    </div>
    <div class="carte">
      <details><summary>Créer un compte de trésorerie</summary>
      <form method="post" action="/tresorerie/comptes">@csrf
        <div class="champs">
          <label>Nom<input name="nom" placeholder="Caisse principale USD" required></label>
          <label>Type<select name="type">@foreach (\App\Models\Compte::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
          <label>Devise<select name="devise"><option>USD</option><option>CDF</option></select></label>
          <label>Solde d'ouverture<input name="solde_initial" value="0" inputmode="decimal"></label>
          <label>Seuil d'alerte (facultatif)<input name="seuil" inputmode="decimal"></label>
        </div><p><button class="btn clair">Créer le compte</button></p>
      </form></details>
    </div>
  </div>
</div>
@endif
<div class="carte defile">
  <h2>Dernières opérations</h2>
  @include('tresorerie._operations', ['ops' => $recentes])
  <p><a href="/tresorerie/operations">Tout le journal</a></p>
</div>
@endsection
