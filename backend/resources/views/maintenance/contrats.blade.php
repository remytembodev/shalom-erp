{{-- Contrats de maintenance : liste par statut, prochaine visite, création. ParcController::contrats. --}}
@extends('layouts.app')
@section('titre', 'Contrats de maintenance')
@section('fil')<a href="/maintenance">Maintenance</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Contrats</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('maintenance', 'w'); @endphp
<div class="entete">
  <div><h1>Contrats de maintenance</h1><p>Chaque contrat programme ses visites préventives : elles sont créées automatiquement une semaine avant la date prévue.</p></div>
  @if ($ecrire)<div class="actions"><button type="button" class="btn or" data-ouvrir="nouveau-contrat"><x-icone nom="plus" taille="17" trait="2.25" />Nouveau contrat</button></div>@endif
</div>
@include('maintenance._onglets')

<div class="carte liste">
  <nav class="vues" aria-label="Statut">
    @foreach (\App\Models\ContratMaintenance::STATUTS as $s)<a href="/maintenance/contrats?statut={{ urlencode($s) }}" @if ($statut === $s) aria-current="page" @endif>{{ $s }}</a>@endforeach
  </nav>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Référence</th><th>Client et objet</th><th>Périodicité</th><th>Prochaine visite</th><th>Technicien</th><th class="n">Montant / période</th></tr></thead>
    <tbody>
    @forelse ($contrats as $c)
    <tr data-href="/maintenance/contrats/{{ $c->id }}">
      <td style="white-space:nowrap"><a href="/maintenance/contrats/{{ $c->id }}"><b>{{ $c->reference }}</b></a></td>
      <td><b style="font-weight:600">{{ $c->tiers->nom }}</b><div class="note">{{ $c->objet }} · {{ pluriel($c->equipements_count, 'équipement(s)') }}</div></td>
      <td>{{ $c->libellePeriodicite() }}</td>
      <td data-valeur="{{ $c->prochaine_visite?->format('Ymd') }}">{{ $c->prochaine_visite ? jour($c->prochaine_visite) : '—' }}
        @if ($c->echu())<div><span class="badge danger">Échu le {{ jour($c->date_fin) }}</span></div>@elseif ($c->finProche())<div><span class="badge alerte">Échéance le {{ jour($c->date_fin) }}</span></div>@endif</td>
      <td>{{ $c->technicien?->name ?? '—' }}</td>
      <td class="n">{{ fmt($c->montant, $c->devise) }}</td>
    </tr>
    @empty
    <tr data-fixe><td colspan="6"><x-vide icone="outil" titre="Aucun contrat {{ mb_strtolower($statut) }}" texte="Un contrat de maintenance programme les visites préventives d'un client et rend ses dépannages non facturables.">
      @if ($ecrire && $statut === 'Actif')<button type="button" class="btn clair petit" data-ouvrir="nouveau-contrat">Créer un contrat</button>@endif
    </x-vide></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $contrats->firstItem() ?? 0 }} à {{ $contrats->lastItem() ?? 0 }} sur {{ $contrats->total() }}</span><div class="pagination">{{ $contrats->links('_pages') }}</div></div>
</div>

@if ($ecrire)
<x-panneau id="nouveau-contrat" titre="Nouveau contrat de maintenance">
  <form method="post" action="/maintenance/contrats">@csrf<input type="hidden" name="_panneau" value="nouveau-contrat">
    <div class="champs-panneau">
      <label>Client<x-choix-distant name="tiers_id" liste="tiers" :valeur="old('tiers_id')" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : null" placeholder="Tapez le nom du client" required /></label>
      <label>Objet<input name="objet" value="{{ old('objet') }}" required placeholder="Ex. : maintenance vidéosurveillance, 16 caméras"></label>
      <div class="champs">
        <label>Visites<select name="periodicite_mois">@foreach (\App\Models\ContratMaintenance::PERIODICITES as $m => $l)<option value="{{ $m }}" @selected(old('periodicite_mois', 3) == $m)>{{ $l }}</option>@endforeach</select></label>
        <label>Délai de dépannage promis (heures)<input type="number" name="delai_intervention_heures" value="{{ old('delai_intervention_heures') }}" min="1" placeholder="Ex. : 24"></label>
        <label>Montant par période<input name="montant" value="{{ old('montant') }}" inputmode="decimal" placeholder="0,00"></label>
        <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', 'USD') === $d)>{{ $d }}</option>@endforeach</select></label>
        <label>Début<input type="date" name="date_debut" value="{{ old('date_debut', today()->toDateString()) }}" required></label>
        <label>Fin (facultatif)<input type="date" name="date_fin" value="{{ old('date_fin') }}"></label>
        <label>Première visite<input type="date" name="prochaine_visite" value="{{ old('prochaine_visite') }}"></label>
        <label>Technicien attitré<select name="technicien_id"><option value="">—</option>@foreach ($techniciens as $t)<option value="{{ $t->id }}" @selected(old('technicien_id') == $t->id)>{{ $t->name }}</option>@endforeach</select></label>
      </div>
      <label>Notes<textarea name="notes" rows="2" placeholder="Conditions particulières, exclusions">{{ old('notes') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer le contrat</button></div>
  </form>
</x-panneau>
@endif
@endsection
