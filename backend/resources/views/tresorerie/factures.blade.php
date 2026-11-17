{{-- Liste des factures filtrable par statut. FactureController::index. --}}
@extends('layouts.app')
@section('titre', 'Factures')
@section('contenu')
<div class="entete">
  <div><h1>Factures clients</h1></div>
  <div class="actions">
    <form class="ligne" method="get"><select name="statut" style="width:auto"><option value="">Tous les statuts</option>@foreach (['Impayée', 'Partielle', 'Payée', 'Annulée'] as $s)<option @selected(request('statut') === $s)>{{ $s }}</option>@endforeach</select><button class="btn clair">Filtrer</button></form>
    @if (auth()->user()->peut('tresorerie', 'w'))<a class="btn or" href="/factures/nouvelle"><x-icone nom="plus" taille="18" trait="2.25" />Nouvelle facture</a>@endif
  </div>
</div>
<div class="carte liste"><div class="defile"><table data-triable>
  <thead><tr><th>Numéro</th><th>Client</th><th>Date</th><th>Échéance</th><th class="n">Total</th><th class="n">Payé</th><th class="n">Reste</th><th>Statut</th></tr></thead><tbody>
  @forelse ($factures as $f)
  <tr data-href="/factures/{{ $f->id }}"><td><a href="/factures/{{ $f->id }}"><b>{{ $f->numero }}</b></a></td><td>{{ $f->tiers->nom }}</td><td>{{ jour($f->date) }}</td><td>{{ jour($f->echeance) }}</td>
    <td class="n">{{ fmt($f->total, $f->devise) }}</td><td class="n">{{ fmt($f->paye()) }}</td><td class="n">{{ fmt($f->reste()) }}</td>
    <td><span class="badge {{ $f->statut() === 'Payée' ? 'ok' : ($f->enRetard() ? 'danger' : ($f->statut() === 'Partielle' ? 'alerte' : '')) }}">{{ $f->statut() }}{{ $f->enRetard() ? ' · en retard' : '' }}</span></td></tr>
  @empty <tr data-fixe><td colspan="8"><x-vide icone="facture" titre="Aucune facture" /></td></tr>
  @endforelse
</tbody></table></div></div>
@endsection
