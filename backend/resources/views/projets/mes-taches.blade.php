{{-- « Mes tâches » groupées par urgence (40 au plus par groupe). TacheController::mesTaches ($groupes, $reste). --}}
@extends('layouts.app')
@section('titre', 'Mes tâches')
@section('contenu')
<div class="entete">
  <div><h1>Mes tâches</h1><p>{{ $nb_ouvertes ? pluriel($nb_ouvertes, 'tâche(s) en cours ou à faire') : 'Aucune tâche ouverte' }}</p></div>
</div>
<nav class="onglets" aria-label="Filtrer mes tâches">
  <a href="/mes-taches" @if ($vue === 'ouvertes') aria-current="page" @endif>À faire et en cours</a>
  <a href="/mes-taches?vue=terminees" @if ($vue === 'terminees') aria-current="page" @endif>Terminées</a>
</nav>
@forelse ($groupes as $titre => $taches)
  <section class="carte">
    <h2>{{ $titre }} <span class="note">· {{ $taches->count() }}</span></h2>
    @foreach ($taches as $t)
      <a href="/taches/{{ $t->id }}" class="ligne-tache" style="display:flex;gap:12px;align-items:center;padding:10px 0;text-decoration:none;color:inherit;{{ $loop->first ? '' : 'border-top:1px solid var(--trait-fin)' }}">
        <span style="flex-grow:1;min-width:0">
          <b style="display:block;font-weight:600">{{ $t->titre }}</b>
          <span class="note">{{ $t->projet->nom }}{{ $t->projet->tiers ? ' · '.$t->projet->tiers->nom : '' }}{{ $t->photos_count ? ' · '.pluriel($t->photos_count, 'photo(s)') : '' }}</span>
        </span>
        @if ($t->bloquee())<span class="badge alerte">En attente</span>@endif
        @if ($t->priorite === 'Haute' && $t->statut !== 'Terminé')<span class="badge danger">Prioritaire</span>@endif
        <span class="badge {{ $t->statut === 'Terminé' ? 'ok' : ($t->enRetard() ? 'danger' : ($t->statut === 'En cours' ? 'marque' : '')) }}">{{ $t->statut }}{{ $t->echeance ? ' · '.jour($t->echeance) : '' }}</span>
      </a>
    @endforeach
    @if (($reste[$titre] ?? 0) > 0)<p class="note" style="margin:8px 0 0">+ {{ $reste[$titre] }} autres tâches</p>@endif
  </section>
@empty
  <div class="carte"><x-vide icone="liste" :titre="$vue === 'terminees' ? 'Aucune tâche terminée' : 'Aucune tâche à faire'" /></div>
@endforelse
@endsection
