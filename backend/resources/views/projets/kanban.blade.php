{{-- Tableau des tâches d'un projet par état. ProjetController::kanban ($p). --}}
@extends('layouts.app')
@section('titre', 'Tâches — '.$p->nom)
@section('contenu')
<div class="entete"><div><h1>Tableau des tâches</h1><p>{{ $p->nom }}</p></div><a class="btn clair" href="/projets/{{ $p->id }}">Retour au projet</a></div>
<div class="kanban">
  @foreach (\App\Models\Tache::STATUTS as $i => $statut)
  @php $taches = $p->taches->where('statut', $statut)->sortBy('echeance'); @endphp
  <div class="colonne">
    <h3><span>{{ $statut }}</span><span class="badge">{{ $taches->count() }}</span></h3>
    @foreach ($taches as $t)
    <div class="fiche"><b><a href="/taches/{{ $t->id }}">{{ $t->titre }}</a></b>
      <span class="note">{{ $t->responsable?->name ?? 'Non attribuée' }}{{ $t->echeance ? ' · '.jour($t->echeance) : '' }}</span>
      @if ($t->enRetard())<span class="badge danger">En retard</span>@endif
      @if ($modifiable || $t->responsable_id === auth()->id())
      <form method="post" action="/taches/{{ $t->id }}" style="margin-top:6px">@csrf
        @if ($i > 0)<button class="btn clair petit" name="statut" value="{{ \App\Models\Tache::STATUTS[$i - 1] }}">← {{ \App\Models\Tache::STATUTS[$i - 1] }}</button>@endif
        @if ($i < 2)<button class="btn clair petit" name="statut" value="{{ \App\Models\Tache::STATUTS[$i + 1] }}">{{ \App\Models\Tache::STATUTS[$i + 1] }} →</button>@endif
      </form>
      @endif
    </div>
    @endforeach
  </div>
  @endforeach
</div>
@endsection
