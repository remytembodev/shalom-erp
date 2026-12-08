{{-- Création d'un projet, avec choix d'un modèle. ProjetController::create. --}}
@extends('layouts.app')
@section('titre', 'Nouveau projet')
@section('contenu')
<div class="entete"><div><h1>Nouveau projet</h1></div></div>
<form method="post" action="/projets" class="carte">@csrf
  @php $modelesSupprimes = auth()->user()->estAdmin() ? \App\Models\Modele::onlyTrashed()->orderBy('nom')->get() : collect(); @endphp
@if ($modelesSupprimes->isNotEmpty())
{{-- Administrateur : modèles supprimés, rétablissables --}}
<div class="carte"><h2>Modèles supprimés</h2>
  @foreach ($modelesSupprimes as $m)<form class="ligne" method="post" action="/modeles/{{ $m->id }}/retablir" style="margin-bottom:6px">@csrf<span style="flex:1">{{ $m->nom }} <span class="note">supprimé le {{ jour($m->deleted_at) }}</span></span><button class="btn clair petit">Rétablir</button></form>@endforeach
</div>
@endif
@if ($modeles->isNotEmpty())
  <div class="champs" style="margin-bottom:12px"><label class="large">Partir d'un modèle<select name="modele_id"><option value="">Projet vide</option>@foreach ($modeles as $m)<option value="{{ $m->id }}" @selected(old('modele_id') == $m->id)>{{ $m->nom }} — {{ pluriel(count($m->contenu['taches'] ?? []), 'tâche(s)') }}</option>@endforeach</select></label></div>
  <p class="note">Avec un modèle, indiquez la date de début et le montant du contrat.</p>
  @endif
  @include('projets._champs')<p><button class="btn">Créer le projet</button> <a class="btn clair" href="/projets">Annuler</a></p></form>
@if ($modeles->isNotEmpty())
<div class="carte"><h2>Modèles enregistrés</h2>
  @foreach ($modeles as $m)<form class="ligne" method="post" action="/modeles/{{ $m->id }}/supprimer" data-confirmer="Le modèle sera retiré de la liste ; l'administrateur pourra le rétablir." style="margin-bottom:6px">@csrf
    <span style="flex:1">{{ $m->nom }} <span class="note">{{ pluriel(count($m->contenu['taches'] ?? []), 'tâche(s),') }} {{ pluriel(count($m->contenu['phases'] ?? []), 'phase(s)') }}</span></span>@if (auth()->user()->estAdmin())<button class="btn danger petit">Supprimer</button>@endif</form>@endforeach
</div>
@endif
@endsection
