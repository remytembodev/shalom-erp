{{-- Calendrier du mois en grille ; bouton « Voir tout » seulement avec le droit calendrier_equipe. PlanningController::calendrier. --}}
@extends('layouts.app')
@section('titre', 'Calendrier')
@section('contenu')
@php $q = $miennes ? '&miennes=1' : ''; @endphp
<div class="entete">
  <div><h1>Calendrier — {{ ucfirst($mois->translatedFormat('F Y')) }}</h1><p>{{ $equipe && ! $miennes ? "Échéances de toute l'équipe" : 'Vos échéances' }}</p></div>
  <div class="actions">
    <a class="btn clair" href="/calendrier?mois={{ $mois->copy()->subMonth()->format('Y-m') }}{{ $q }}">« Mois précédent</a>
    <a class="btn clair" href="/calendrier?mois={{ today()->format('Y-m') }}{{ $q }}">Aujourd'hui</a>
    <a class="btn clair" href="/calendrier?mois={{ $mois->copy()->addMonth()->format('Y-m') }}{{ $q }}">Mois suivant »</a>
    @if ($equipe)<a class="btn {{ $miennes ? '' : 'clair' }}" href="/calendrier?mois={{ $mois->format('Y-m') }}{{ $miennes ? '' : '&miennes=1' }}">{{ $miennes ? 'Voir tout' : 'Seulement les miennes' }}</a>@endif
  </div>
</div>
<div class="carte defile">
  <table class="cal">
    <tr>@foreach (['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'] as $j)<th>{{ $j }}</th>@endforeach</tr>
    @foreach ($semaines as $semaine)
    <tr>
      @foreach ($semaine as $jour)
      <td class="{{ $jour->month !== $mois->month ? 'hors' : '' }} {{ $jour->isToday() ? 'auj' : '' }}">
        <div class="num">{{ $jour->day }}</div>
        @foreach ($ev[$jour->toDateString()] ?? [] as $e)
          <a href="{{ $e['lien'] }}" class="cal-ev {{ $e['ton'] }}" title="{{ $e['type'] }} : {{ $e['texte'] }}"><b>{{ $e['type'] }}</b> {{ $e['texte'] }}</a>
        @endforeach
      </td>
      @endforeach
    </tr>
    @endforeach
  </table>
</div>
@endsection
