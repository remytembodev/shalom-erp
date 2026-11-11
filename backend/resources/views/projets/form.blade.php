@extends('layouts.app')
@section('titre', 'Nouveau projet')
@section('contenu')
<div class="entete"><div><h1>Nouveau projet</h1><p>Un projet est aussi créé automatiquement quand une opportunité est gagnée.</p></div></div>
<form method="post" action="/projets" class="carte">@csrf
  @if ($modeles->isNotEmpty())
  <div class="champs" style="margin-bottom:12px"><label class="large">Partir d'un modèle<select name="modele_id"><option value="">Projet vide</option>@foreach ($modeles as $m)<option value="{{ $m->id }}" @selected(old('modele_id') == $m->id)>{{ $m->nom }} — {{ count($m->contenu['taches'] ?? []) }} tâche(s)</option>@endforeach</select></label></div>
  <p class="note">Avec un modèle, renseignez la date de début et le montant du contrat : les dates des tâches et les montants des jalons en sont déduits.</p>
  @endif
  @include('projets._champs')<p><button class="btn">Créer le projet</button> <a class="btn clair" href="/projets">Annuler</a></p></form>
@if ($modeles->isNotEmpty())
<div class="carte"><h2>Modèles enregistrés</h2>
  @foreach ($modeles as $m)<form class="ligne" method="post" action="/modeles/{{ $m->id }}/supprimer" data-confirmer="Supprimer ce modèle ?" style="margin-bottom:6px">@csrf
    <span style="flex:1">{{ $m->nom }} <span class="note">{{ count($m->contenu['taches'] ?? []) }} tâche(s), {{ count($m->contenu['phases'] ?? []) }} phase(s)</span></span><button class="btn danger petit">Supprimer</button></form>@endforeach
</div>
@endif
@endsection
