@extends('layouts.app')
@section('titre', 'Journal des opérations')
@section('contenu')
<div class="entete">
  <div><h1>Journal des opérations</h1><p>Aucune écriture n'est supprimée : une erreur se corrige par une annulation, qui reste visible.</p></div>
  <div class="actions"><a class="btn clair" href="/tresorerie/operations?{{ http_build_query(request()->query() + ['format' => 'csv']) }}">Exporter (Excel/CSV)</a><button class="btn clair" data-imprimer>Imprimer / PDF</button></div>
</div>
<div class="carte no-print">
  <form class="ligne" method="get">
    <label>Compte<select name="compte"><option value="">Tous</option>@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(request('compte') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
    <label>Catégorie<select name="categorie"><option value="">Toutes</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('categorie') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
    <label>Projet<select name="projet"><option value="">Tous</option>@foreach (\App\Models\Projet::orderBy('nom')->get() as $p)<option value="{{ $p->id }}" @selected(request('projet') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
    <label class="etroit">Sens<select name="sens"><option value="">Tous</option><option value="entree" @selected(request('sens') === 'entree')>Entrées</option><option value="sortie" @selected(request('sens') === 'sortie')>Sorties</option></select></label>
    <label class="etroit">Du<input type="date" name="du" value="{{ request('du') }}"></label><label class="etroit">Au<input type="date" name="au" value="{{ request('au') }}"></label>
    <button class="btn clair">Filtrer</button>
  </form>
</div>
<div class="carte defile">
  @include('tresorerie._operations', ['ops' => $ops])
  <div class="pagination no-print">{{ $ops->links('_pages') }}</div>
</div>
@endsection
