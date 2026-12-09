{{-- Rapprochement bancaire : import du relevé, pointage (200 écritures au plus affichées, total exact). RapprochementController::index. --}}
@extends('layouts.app')
@section('titre', 'Rapprochement bancaire')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Rapprochement</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('tresorerie', 'w'); @endphp
<div class="entete">
  <div><h1>Rapprochement bancaire</h1><p>Comparez les écritures d'Ekenge Pilote au relevé de la banque ou du compte mobile money</p></div>
  @if ($compte)<form class="ligne" method="get"><select name="compte" style="width:auto" aria-label="Compte à rapprocher">@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected($c->id === $compte->id)>{{ $c->nom }}</option>@endforeach</select><button class="btn clair">Changer de compte</button></form>@endif
</div>
@include('tresorerie._onglets')
@if (! $compte)<div class="carte"><p class="note">Aucun compte bancaire ou mobile money. Créez-en un dans « Comptes et soldes ».</p></div>@else
<div class="grille">
  <div class="carte"><div class="etiquette">Solde dans Ekenge Pilote</div><div class="chiffre">{{ fmt($solde) }} <small>{{ $compte->devise }}</small></div></div>
  <div class="carte"><div class="etiquette">Solde pointé</div><div class="chiffre">{{ fmt($pointe) }} <small>{{ $compte->devise }}</small></div><div class="note">Doit être égal au solde du relevé</div></div>
  <div class="carte"><div class="etiquette">Écritures non pointées</div><div class="chiffre">{{ $nbOps }}</div><div class="note">{{ fmt($solde - $pointe, $compte->devise) }}</div></div>
  <div class="carte"><div class="etiquette">Lignes du relevé sans écriture</div><div class="chiffre">{{ $lignes->count() }}</div></div>
</div>
@if ($ecrire)
<div class="carte">
  <h2>Importer un relevé (fichier CSV)</h2>
  <form class="ligne" method="post" action="/tresorerie/rapprochement/import" enctype="multipart/form-data">@csrf
    <input type="hidden" name="compte_id" value="{{ $compte->id }}"><label>Fichier<input type="file" name="fichier" accept=".csv,text/csv" required></label><button class="btn">Importer et rapprocher</button></form>
  <p class="note">Colonnes : date ; libellé ; montant (négatif pour une sortie) — ou date ; libellé ; débit ; crédit. Les lignes de même montant qu'une écriture, à 5 jours près, sont rapprochées automatiquement. Une ligne déjà importée est ignorée.</p>
</div>
@endif
<div class="deux">
  <div class="carte defile">
    <h2>Écritures d'Ekenge Pilote non pointées</h2>
    <table><tr><th>Date</th><th>Libellé</th><th class="n">Montant</th><th></th></tr>
    @forelse ($ops as $o)
    @php $m = $o->sens === 'entree' ? $o->montant : -$o->montant; $possibles = $lignes->filter(fn ($l) => abs($l->montant - $m) < 0.005); @endphp
    <tr><td>{{ jour($o->date) }}</td><td>{{ $o->libelle }}</td><td class="n">{{ fmt($m) }}</td>
      <td>@if ($ecrire)<form class="ligne" method="post" action="/tresorerie/rapprochement/pointer">@csrf<input type="hidden" name="operation_id" value="{{ $o->id }}">
        @if ($possibles->isNotEmpty())<select name="ligne_id" style="width:auto"><option value="">Sans ligne du relevé</option>@foreach ($possibles as $l)<option value="{{ $l->id }}" @selected($loop->first)>{{ jour($l->date) }} {{ \Illuminate\Support\Str::limit($l->libelle, 24) }}</option>@endforeach</select>@endif
        <button class="btn clair petit">Pointer</button></form>@endif</td></tr>
    @empty <tr><td colspan="4" class="note">Toutes les écritures sont pointées.</td></tr>
    @endforelse</table>
  </div>
  <div class="carte defile">
    <h2>Lignes du relevé sans écriture dans Ekenge Pilote</h2>
    <table><tr><th>Date</th><th>Libellé</th><th class="n">Montant</th><th></th></tr>
    @forelse ($lignes as $l)
    <tr><td>{{ jour($l->date) }}</td><td>{{ $l->libelle }}</td><td class="n">{{ fmt($l->montant) }}</td>
      <td>@if ($ecrire)<form method="post" action="/tresorerie/rapprochement/lignes/{{ $l->id }}/retirer">@csrf<button class="btn danger petit">Retirer</button></form>@endif</td></tr>
    @empty <tr><td colspan="4" class="note">Aucune ligne en attente.</td></tr>
    @endforelse</table>
    <p class="note">Une ligne qui reste ici est une opération que la banque a passée mais qui n'est pas saisie dans Ekenge Pilote (frais bancaires, virement reçu…) : saisissez-la dans « Comptes et soldes », puis pointez-la.</p>
  </div>
</div>
<div class="carte defile">
  <h2>Derniers pointages</h2>
  <table>@forelse ($recents as $o)<tr><td>{{ jour($o->date) }}</td><td>{{ $o->libelle }}</td><td class="n">{{ fmt($o->sens === 'entree' ? $o->montant : -$o->montant) }}</td><td class="note">pointée au {{ jour($o->rapproche_le) }}</td>
    <td>@if ($ecrire)<form method="post" action="/tresorerie/rapprochement/depointer/{{ $o->id }}">@csrf<button class="btn clair petit">Retirer le pointage</button></form>@endif</td></tr>
    @empty <tr><td class="note">Aucun pointage.</td></tr>@endforelse</table>
</div>
@endif
@endsection
