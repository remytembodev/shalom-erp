{{-- Diagramme de Gantt d'un projet (tâches, dépendances, jalons). PlanningController::gantt ($p). --}}
@extends('layouts.app')
@section('titre', 'Gantt — '.$p->nom)
@section('contenu')
@php
  $pct = fn ($date) => round(100 * $min->diffInDays($date) / $jours, 3);
  $auj = today()->between($min, $min->copy()->addDays($jours)) ? $pct(today()) + 50 / $jours : null;
  $phase = false;
@endphp
<div class="entete">
  <div><h1>Diagramme de Gantt</h1><p>{{ $p->nom }} · du {{ jour($min) }} au {{ jour($min->copy()->addDays($jours - 1)) }}</p></div>
  <div class="actions"><button class="btn clair" data-imprimer>Imprimer / PDF</button><a class="btn clair" href="/projets/{{ $p->id }}">Retour au projet</a></div>
</div>
<div class="carte defile">
  @if ($lignes->isEmpty())<p class="note">Aucune tâche datée. Donnez un début et une échéance aux tâches pour les voir ici.</p>@else
  <div class="gantt" style="min-width:{{ max(760, 230 + $jours * 14) }}px">
    <div class="g-ligne g-tete"><div class="g-nom">Tâche</div><div class="g-piste">
      @for ($s = 0; $s * 7 < $jours; $s++)<span class="g-sem" style="left:{{ round(100 * $s * 7 / $jours, 3) }}%">{{ $min->copy()->addWeeks($s)->format('d/m') }}</span>@endfor
    </div></div>
    @foreach ($lignes as $l)
      @if ($phase !== $l->t->phase_id)
        @php $phase = $l->t->phase_id; @endphp
        <div class="g-ligne g-phase"><div class="g-nom">{{ $p->phases->firstWhere('id', $phase)?->nom ?? 'Sans phase' }}</div><div class="g-piste"></div></div>
      @endif
      @php
        $conflit = $l->t->precedente && $l->t->precedente->echeance && $l->debut->lt($l->t->precedente->echeance);
        $ton = $l->t->statut === 'Terminé' ? 'ok' : ($l->t->enRetard() ? 'danger' : ($l->t->statut === 'En cours' ? 'cours' : ''));
      @endphp
      <div class="g-ligne">
        <div class="g-nom"><a href="/taches/{{ $l->t->id }}">{{ $l->t->titre }}</a>
          <div class="note">{{ $l->t->responsable?->name ?? 'Non attribuée' }}@if ($l->t->precedente) · après « {{ $l->t->precedente->titre }} »@endif
            @if ($conflit)<span class="badge danger">Commence avant la fin de la tâche précédente</span>@endif</div></div>
        <div class="g-piste">
          @for ($s = 1; $s * 7 < $jours; $s++)<i class="g-trait" style="left:{{ round(100 * $s * 7 / $jours, 3) }}%"></i>@endfor
          @if ($auj !== null)<i class="g-auj" style="left:{{ $auj }}%"></i>@endif
          <a href="/taches/{{ $l->t->id }}" class="g-barre {{ $ton }}" title="{{ $l->t->titre }} : {{ jour($l->debut) }} → {{ jour($l->fin) }} ({{ $l->t->statut }})"
             style="left:{{ $pct($l->debut) }}%;width:{{ round(100 * ($l->debut->diffInDays($l->fin) + 1) / $jours, 3) }}%"></a>
        </div>
      </div>
    @endforeach
    @if ($p->jalons->whereNotNull('echeance')->isNotEmpty())
    <div class="g-ligne g-phase"><div class="g-nom">Jalons</div><div class="g-piste"></div></div>
    @foreach ($p->jalons->whereNotNull('echeance') as $j)
      <div class="g-ligne"><div class="g-nom">{{ $j->nom }}<div class="note">{{ jour($j->echeance) }}</div></div>
        <div class="g-piste">@if ($auj !== null)<i class="g-auj" style="left:{{ $auj }}%"></i>@endif<i class="g-jalon {{ $j->atteint ? 'ok' : '' }}" style="left:{{ $pct($j->echeance) + 50 / $jours }}%" title="{{ $j->nom }}"></i></div></div>
    @endforeach
    @endif
  </div>
  <p class="note" style="margin-top:12px"><span class="g-leg"></span> À faire <span class="g-leg cours"></span> En cours <span class="g-leg ok"></span> Terminé <span class="g-leg danger"></span> En retard · trait rouge : aujourd'hui · losange : jalon. Cliquez sur une barre pour modifier les dates ou la dépendance.</p>
  @endif
  @if ($sansDate->isNotEmpty())<p class="note">Tâches sans date, absentes du diagramme : @foreach ($sansDate as $t)<a href="/taches/{{ $t->id }}">{{ $t->titre }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>@endif
</div>
@endsection
