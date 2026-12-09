{{-- Liste paginée des projets visibles. ProjetController::index ($projets). --}}
@extends('layouts.app')
@section('titre', 'Projets')
@section('contenu')
<div class="entete">
  <div><h1>Projets</h1><p>{{ pluriel($projets->total(), 'projet(s)') }}</p></div>
  <div class="actions">
    <form class="ligne" method="get"><input name="q" value="{{ request('q') }}" placeholder="Rechercher" style="width:160px">
      <select name="statut" style="width:auto" aria-label="Filtrer par statut"><option value="">Tous les statuts</option>@foreach (\App\Models\Projet::STATUTS as $s)<option @selected(request('statut') === $s)>{{ $s }}</option>@endforeach</select><button class="btn clair">Filtrer</button></form>
    @if (auth()->user()->peut('projets', 'w'))<a class="btn or" href="/projets/nouveau"><x-icone nom="plus" taille="18" trait="2.25" />Nouveau projet</a>@endif
  </div>
</div>
<div class="carte liste"><div class="defile"><table data-triable>
  <thead><tr><th>Projet</th><th>Client</th><th>Chef de projet</th><th>Fin prévue</th><th>Statut</th><th>Avancement</th><th>Alertes</th></tr></thead><tbody>
  @forelse ($projets as $p)
  @php $retards = $p->taches->filter->enRetard()->count(); $ab = $p->alerteBudget(); @endphp
  <tr data-href="/projets/{{ $p->id }}"><td><a href="/projets/{{ $p->id }}"><b>{{ $p->nom }}</b></a></td><td>{{ $p->tiers?->nom }}</td><td>{{ $p->chef?->name ?? '—' }}</td><td>{{ jour($p->fin) }}</td>
    <td><span class="badge {{ ['En cours' => 'marque', 'Terminé' => 'ok', 'Suspendu' => 'alerte', 'Annulé' => 'danger'][$p->statut] ?? '' }}">{{ $p->statut }}</span></td>
    <td><div class="barre-av"><span style="width:{{ $p->avancement() }}%"></span></div><span class="note">{{ $p->avancement() }} %</span></td>
    <td>@if ($retards)<span class="badge danger">{{ pluriel($retards, 'tâche(s) en retard') }}</span>@endif @if ($ab)<span class="badge {{ $ab === 'depasse' ? 'danger' : 'alerte' }}">{{ $ab === 'depasse' ? 'Budget dépassé' : 'Budget à 80 %' }}</span>@endif</td></tr>
  @empty <tr data-fixe><td colspan="7"><x-vide icone="mallette" titre="Aucun projet" /></td></tr>
  @endforelse
</tbody></table></div></div>
{{ $projets->links() }}
@endsection
