{{-- Liste des fournisseurs avec commandes en cours et dettes à payer. AchatController::fournisseurs. --}}
@extends('layouts.app')
@section('titre', 'Fournisseurs')
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Fournisseurs</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('achats', 'w'); @endphp
<div class="entete">
  <div><h1>Fournisseurs</h1><p>Coordonnées, commandes en cours et montants dus.</p></div>
  @if ($ecrire)<div class="actions"><button type="button" class="btn or" data-ouvrir="nouveau"><x-icone nom="plus" taille="17" trait="2.25" />Nouveau fournisseur</button></div>@endif
</div>
@include('achats._onglets')
<div class="carte liste">
  <form method="get" style="padding:0 0 10px;max-width:360px"><input type="search" name="q" value="{{ request('q') }}" placeholder="Nom, contact ou secteur" aria-label="Rechercher un fournisseur"></form>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Fournisseur</th><th>Contact</th><th>Secteur</th><th class="n">Commandes en cours</th><th class="n">À payer</th></tr></thead>
    <tbody>
    @forelse ($fournisseurs as $t)
    <tr data-href="/achats/fournisseurs/{{ $t->id }}">
      <td><a href="/achats/fournisseurs/{{ $t->id }}"><b>{{ $t->nom }}</b></a></td>
      <td>{{ $t->contact ?: '—' }}@if ($t->telephone)<div class="note">{{ $t->telephone }}</div>@endif</td>
      <td>{{ $t->secteur ?: '—' }}</td>
      <td class="n">{{ $encours[$t->id] ?? 0 }}</td>
      <td class="n">{{ ($dettes[$t->id] ?? collect())->groupBy('devise')->map(fn ($d, $dev) => fmt($d->sum('montant'), $dev))->implode(' · ') ?: '—' }}</td>
    </tr>
    @empty
    <tr data-fixe><td colspan="5"><x-vide icone="personnes" titre="Aucun fournisseur" texte="Créez la fiche d'un fournisseur pour lui passer des commandes et suivre ses factures.">
      @if ($ecrire)<button type="button" class="btn clair petit" data-ouvrir="nouveau">Créer un fournisseur</button>@endif
    </x-vide></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $fournisseurs->firstItem() ?? 0 }} à {{ $fournisseurs->lastItem() ?? 0 }} sur {{ $fournisseurs->total() }}</span><div class="pagination">{{ $fournisseurs->links('_pages') }}</div></div>
</div>

@if ($ecrire)
<x-panneau id="nouveau" titre="Nouveau fournisseur">
  <form method="post" action="/achats/fournisseurs">@csrf<input type="hidden" name="_panneau" value="nouveau">
    <div class="champs-panneau">@include('achats._champs-fournisseur', ['t' => null])</div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer le fournisseur</button></div>
  </form>
</x-panneau>
@endif
@endsection
