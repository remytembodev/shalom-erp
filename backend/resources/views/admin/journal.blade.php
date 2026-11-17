{{-- Journal des actions sensibles, avec recherche et pagination. AdminController::journal ($lignes). --}}
@extends('layouts.app')
@section('titre', "Journal d'audit")
@section('contenu')
<div class="entete"><div><h1>Journal d'audit</h1><p>Qui a fait quoi, et quand. Ce journal ne peut pas être modifié.</p></div>
  <form class="ligne" method="get"><input name="q" value="{{ request('q') }}" placeholder="Rechercher une action" style="width:220px"><button class="btn clair">Filtrer</button></form></div>
<div class="carte defile"><table>
  <tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détail</th></tr>
  @foreach ($lignes as $l)<tr><td style="white-space:nowrap">{{ $l->created_at->format('d/m/Y H:i') }}</td><td>{{ $l->user?->name ?? '—' }}</td><td>{{ $l->action }}{{ $l->entite_id ? ' (n° '.$l->entite_id.')' : '' }}</td><td>{{ $l->detail }}</td></tr>@endforeach
</table><div class="pagination">{{ $lignes->links('_pages') }}</div></div>
@endsection
