{{-- Rapports financiers d'une période. TresorerieController::rapports. --}}
@extends('layouts.app')
@section('titre', 'Rapports financiers')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Rapports</span>@endsection
@section('contenu')
<div class="entete">
  <div><h1>Rapports financiers</h1><p>Montants en USD (taux du jour de chaque opération). Transferts internes et écritures annulées exclus.</p></div>
  <div class="actions no-print"><form class="ligne" method="get"><label class="etroit">Du<input type="date" name="du" value="{{ $du }}"></label><label class="etroit">Au<input type="date" name="au" value="{{ $au }}"></label><button class="btn clair">Afficher</button></form><button class="btn clair" data-imprimer>Imprimer / PDF</button></div>
</div>
@include('tresorerie._onglets')
<div class="grille">
  <div class="carte"><div class="etiquette">Recettes</div><div class="chiffre">{{ fmt($recettes->sum()) }} <small>USD</small></div></div>
  <div class="carte"><div class="etiquette">Dépenses</div><div class="chiffre">{{ fmt($depenses->sum()) }} <small>USD</small></div></div>
  <div class="carte"><div class="etiquette">Résultat de la période</div><div class="chiffre">{{ fmt($recettes->sum() - $depenses->sum()) }} <small>USD</small></div></div>
</div>
<div class="deux">
  @foreach (['Recettes par catégorie' => $recettes, 'Dépenses par catégorie' => $depenses] as $titre => $lignes)
  <div class="carte"><h2>{{ $titre }}</h2><table>@forelse ($lignes as $cat => $m)<tr><td>{{ $cat }}</td><td class="n">{{ fmt($m) }}</td></tr>@empty <tr><td class="note">Aucune opération sur la période.</td></tr>@endforelse</table></div>
  @endforeach
  <div class="carte"><h2>Par projet</h2><table><tr><th>Projet</th><th class="n">Encaissé</th><th class="n">Dépensé</th><th class="n">Solde</th></tr>
    @forelse ($parProjet as $nom => $l)<tr><td>{{ $nom }}</td><td class="n">{{ fmt($l['entrees']) }}</td><td class="n">{{ fmt($l['sorties']) }}</td><td class="n">{{ fmt($l['entrees'] - $l['sorties']) }}</td></tr>
    @empty <tr><td colspan="4" class="note">Aucune opération rattachée à un projet.</td></tr>@endforelse</table></div>
  <div class="carte"><h2>Six derniers mois</h2><table><tr><th>Mois</th><th class="n">Recettes</th><th class="n">Dépenses</th><th class="n">Résultat</th></tr>
    @forelse ($parMois as $mois => $l)<tr><td>{{ ucfirst(\Illuminate\Support\Carbon::parse($mois.'-01')->translatedFormat('F Y')) }}</td><td class="n">{{ fmt($l['entrees']) }}</td><td class="n">{{ fmt($l['sorties']) }}</td><td class="n">{{ fmt($l['entrees'] - $l['sorties']) }}</td></tr>
    @empty <tr><td colspan="4" class="note">Aucune opération.</td></tr>@endforelse</table></div>
</div>
@endsection
