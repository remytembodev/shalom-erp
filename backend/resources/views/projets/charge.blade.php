{{-- Charge par personne sur 4 semaines : tâches, retards, heures saisies. PlanningController::charge. --}}
@extends('layouts.app')
@section('titre', 'Charge par personne')
@section('contenu')
<div class="entete"><div><h1>Charge par personne</h1><p>Tâches non terminées des projets actifs, par semaine d'échéance, et heures saisies</p></div><a class="btn clair" href="/projets">Retour aux projets</a></div>
<div class="carte defile"><table>
  <tr><th>Personne</th><th class="n">Tâches ouvertes</th><th>En retard</th>
    @foreach ($semaines as $i => $s)<th>{{ $i === 0 ? 'Cette semaine' : 'Sem. du '.$s[0]->format('d/m') }}</th>@endforeach
    <th class="n">Sans date</th><th class="n">Heures cette semaine</th><th class="n">Heures ce mois</th></tr>
  @forelse ($lignes as $l)
  <tr><td><b>{{ $l['user']->name }}</b><div class="note">{{ $l['user']->libelleRole() }}</div></td>
    <td class="n">{{ $l['ouvertes'] }}</td>
    <td>@forelse ($l['retard'] as $t)<a class="badge danger" href="/taches/{{ $t->id }}">{{ $t->titre }}</a> @empty <span class="badge ok">Aucun</span>@endforelse</td>
    @foreach ($l['semaines'] as $taches)
    <td>@foreach ($taches as $t)<a class="badge {{ $taches->count() > 5 ? 'alerte' : 'marque' }}" href="/taches/{{ $t->id }}" title="{{ $t->projet->nom }}">{{ $t->titre }}</a> @endforeach
      @if ($taches->count() > 5)<div class="note">{{ $taches->count() }} tâches : semaine chargée</div>@endif</td>
    @endforeach
    <td class="n">{{ $l['sansDate'] }}</td><td class="n">{{ fmt($l['heures']) }}</td><td class="n">{{ fmt($l['heuresMois']) }}</td></tr>
  @empty <tr><td colspan="10" class="note">Aucune tâche attribuée.</td></tr>
  @endforelse
</table></div>
@endsection
