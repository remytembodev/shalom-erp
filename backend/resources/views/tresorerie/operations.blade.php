{{-- Journal des opérations filtrable, export CSV. TresorerieController::operations. --}}
@extends('layouts.app')
@section('titre', 'Journal des opérations')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Opérations</span>@endsection
@section('contenu')
@php
  $projetsListe = \App\Models\Projet::orderBy('nom')->get();
  $filtres = array_filter([
    'compte' => request('compte') ? 'Compte : '.($comptes->firstWhere('id', request('compte'))?->nom ?? '?') : null,
    'categorie' => request('categorie') ? 'Catégorie : '.($categories->firstWhere('id', request('categorie'))?->nom ?? '?') : null,
    'projet' => request('projet') ? 'Projet : '.($projetsListe->firstWhere('id', request('projet'))?->nom ?? '?') : null,
    'sens' => request('sens') ? (request('sens') === 'entree' ? 'Entrées seulement' : 'Sorties seulement') : null,
    'du' => request('du') ? 'Depuis le '.jour(request('du')) : null,
    'au' => request('au') ? "Jusqu'au ".jour(request('au')) : null,
  ]);
  $sans = fn ($cle) => '/tresorerie/operations?'.http_build_query(request()->except(['page', $cle]));
@endphp
<div class="entete">
  <div><h1>Journal des opérations</h1></div>
  <div class="actions"><a class="btn clair" href="/tresorerie/operations?{{ http_build_query(request()->query() + ['format' => 'csv']) }}"><x-icone nom="telecharger" taille="17" />Exporter</a><button class="btn clair" data-imprimer>Imprimer / PDF</button>
  @if (auth()->user()->peut('tresorerie', 'w'))<a class="btn or" href="/tresorerie#nouvelle-operation"><x-icone nom="plus" taille="17" trait="2.25" />Nouvelle opération</a>@endif</div>
</div>
@include('tresorerie._onglets')
<div class="carte liste">
  <form class="outils no-print" method="get">
    <details class="deroulant filtres">
      <summary class="btn clair"><x-icone nom="filtre" taille="16" />Filtres @if (count($filtres))<span class="badge marque">{{ count($filtres) }}</span>@endif</summary>
      <div class="deroulant-panneau">
        <label>Compte<select name="compte"><option value="">Tous</option>@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(request('compte') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
        <label>Catégorie<select name="categorie"><option value="">Toutes</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('categorie') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
        <label>Projet<select name="projet"><option value="">Tous</option>@foreach ($projetsListe as $p)<option value="{{ $p->id }}" @selected(request('projet') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <label>Sens<select name="sens"><option value="">Tous</option><option value="entree" @selected(request('sens') === 'entree')>Entrées</option><option value="sortie" @selected(request('sens') === 'sortie')>Sorties</option></select></label>
        <div class="deux-champs"><label>Du<input type="date" name="du" value="{{ request('du') }}"></label><label>Au<input type="date" name="au" value="{{ request('au') }}"></label></div>
        <div class="actions fin" style="margin-top:16px"><a class="btn clair petit" href="/tresorerie/operations">Réinitialiser</a><button class="btn clair petit">Appliquer</button></div>
      </div>
    </details>
    <span class="note">{{ pluriel($ops->total(), 'opération(s)') }}</span>
  </form>
  @if (count($filtres))
  <div class="filtres-pastilles no-print" aria-label="Filtres actifs">
    @foreach ($filtres as $cle => $texte)<span class="pastille-filtre">{{ $texte }}<a href="{{ $sans($cle) }}" aria-label="Retirer le filtre {{ $texte }}"><x-icone nom="croix" taille="14" /></a></span>@endforeach
    <a class="lien-discret" href="/tresorerie/operations">Tout effacer</a>
  </div>
  @endif
  <div class="defile">@include('tresorerie._operations', ['ops' => $ops])</div>
  <div class="pied-liste no-print"><span>{{ $ops->firstItem() ?? 0 }} à {{ $ops->lastItem() ?? 0 }} sur {{ $ops->total() }}</span><div class="pagination">{{ $ops->links('_pages') }}</div></div>
</div>
@endsection
