{{-- Résultats de la recherche globale, regroupés par type. RechercheController ($groupes). --}}
@extends('layouts.app')
@section('titre', 'Recherche')
@section('contenu')
<div class="entete"><div><h1>Recherche</h1></div></div>
<div class="carte"><form class="ligne" method="get" action="/recherche"><label>Rechercher partout<input name="q" value="{{ $q }}" placeholder="Nom, téléphone, numéro de facture, tâche, libellé…" autofocus></label><button class="btn">Rechercher</button></form></div>
@if (mb_strlen($q) >= 2 && ! $groupes)<div class="carte"><p class="note">Aucun résultat pour « {{ $q }} ».</p></div>@endif
@if ($q !== '' && mb_strlen($q) < 2)<div class="carte"><p class="note">Saisissez au moins deux caractères.</p></div>@endif
@foreach ($groupes as $titre => $lignes)
<div class="carte"><h2>{{ $titre }} <span class="badge">{{ $lignes->count() }}</span></h2>
  @foreach ($lignes as $l)<p style="margin:0 0 6px"><a href="{{ $l['lien'] }}"><b>{{ $l['titre'] }}</b></a> <span class="note">{{ $l['detail'] }}</span></p>@endforeach
</div>
@endforeach
@endsection
