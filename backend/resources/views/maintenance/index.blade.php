{{-- Interventions de maintenance (visites préventives et dépannages) : vues, recherche, liste. InterventionController::index. --}}
@extends('layouts.app')
@section('titre', 'Maintenance')
@section('fil')<span>Opérations</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Maintenance</span>@endsection
@section('contenu')
@php
  $u = auth()->user();
  $ecrire = $u->peut('maintenance', 'w');
  $vues = $u->peut('maintenance') ? \App\Http\Controllers\InterventionController::VUES : ['miennes' => 'Mes interventions', 'terminees' => 'Terminées'];
  $tonStatut = ['Nouvelle' => 'alerte', 'Planifiée' => 'marque', 'En cours' => 'marque', 'Terminée' => 'ok', 'Annulée' => ''];
@endphp
<div class="entete">
  <div><h1>Maintenance et SAV</h1><p>Visites préventives des contrats et dépannages signalés par les clients.</p></div>
  @if ($ecrire)<div class="actions"><button type="button" class="btn or" data-ouvrir="nouvelle-intervention"><x-icone nom="plus" taille="17" trait="2.25" />Nouveau dépannage</button></div>@endif
</div>
@include('maintenance._onglets')

<div class="carte liste">
  <nav class="vues" aria-label="Vues">
    @foreach ($vues as $cle => $libelle)
      <a href="/maintenance?{{ http_build_query(['vue' => $cle] + ($q ? ['q' => $q] : [])) }}" @if ($vue === $cle) aria-current="page" @endif>{{ $libelle }}@if (isset($compteurs[$cle]))<span class="n">{{ $compteurs[$cle] }}</span>@endif</a>
    @endforeach
  </nav>
  <form class="outils" method="get" role="search">
    <input type="hidden" name="vue" value="{{ $vue }}">
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ $q }}" placeholder="Numéro, objet, client"></label>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Numéro</th><th>Client et objet</th><th>Type</th><th>Prévue le</th><th>Technicien</th><th>Statut</th></tr></thead>
    <tbody>
    @forelse ($interventions as $i)
    <tr data-href="/interventions/{{ $i->id }}">
      <td style="white-space:nowrap"><a href="/interventions/{{ $i->id }}"><b>{{ $i->numero }}</b></a></td>
      <td><b style="font-weight:600">{{ $i->tiers->nom }}</b>
        @if ($i->priorite === 'Urgente')<span class="badge danger">Urgent</span>@endif
        <div class="note">{{ $i->titre }}@if ($i->equipement) · {{ $i->equipement->libelle() }}@endif</div></td>
      <td>{{ $i->libelleType() }}@if ($i->couverte)<div class="note">sous contrat / garantie</div>@endif</td>
      <td data-valeur="{{ $i->date_prevue?->format('YmdHi') }}" style="white-space:nowrap">{{ $i->date_prevue ? $i->date_prevue->format('d/m/Y H:i') : '—' }}
        @if ($i->enRetard())<div><span class="badge danger">En retard</span></div>@endif
        @if ($i->ouverte() && $i->delaiDepasse())<div><span class="badge danger" title="Arrivée promise avant le {{ $i->echeanceDelai()->format('d/m/Y à H:i') }}">Délai promis dépassé</span></div>@endif</td>
      <td>@if ($i->technicien)<div class="cellule-nom" style="min-width:0"><x-initiales :nom="$i->technicien->name" /><span>{{ $i->technicien->name }}</span></div>@else<span class="badge alerte">À confier</span>@endif</td>
      <td><span class="badge {{ $tonStatut[$i->statut] ?? '' }}">{{ $i->statut }}</span>@if ($i->signee_le)<div class="note">bon signé</div>@endif</td>
    </tr>
    @empty
    <tr data-fixe><td colspan="6">
      <x-vide icone="outil" titre="Aucune intervention" texte="Les visites préventives des contrats apparaissent ici automatiquement une semaine avant leur date ; les dépannages s'enregistrent avec « Nouveau dépannage ».">
        @if ($ecrire)<button type="button" class="btn clair petit" data-ouvrir="nouvelle-intervention">Enregistrer un dépannage</button>@endif
      </x-vide>
    </td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $interventions->firstItem() ?? 0 }} à {{ $interventions->lastItem() ?? 0 }} sur {{ $interventions->total() }}</span><div class="pagination">{{ $interventions->links('_pages') }}</div></div>
</div>

@if ($ecrire)
<x-panneau id="nouvelle-intervention" titre="Nouveau dépannage">
  <form method="post" action="/interventions">@csrf<input type="hidden" name="_panneau" value="nouvelle-intervention">
    <div class="champs-panneau">
      <label>Client<x-choix-distant name="tiers_id" liste="tiers" :valeur="old('tiers_id')" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : null" placeholder="Tapez le nom du client" required /></label>
      <label>Équipement concerné (facultatif)<x-choix-distant name="equipement_id" liste="equipements" :valeur="old('equipement_id')" :libelle="old('equipement_id') ? \App\Models\Equipement::find(old('equipement_id'))?->libelle() : null" placeholder="Désignation, n° de série ou client" /></label>
      <label>Panne signalée<input name="titre" value="{{ old('titre') }}" required placeholder="Ex. : caméra du parking hors service"></label>
      <label>Détails<textarea name="description" rows="3" placeholder="Ce que le client a décrit, ses disponibilités, la personne à contacter">{{ old('description') }}</textarea></label>
      <fieldset class="choix-segment"><legend>Priorité</legend>
        @foreach (\App\Models\Intervention::PRIORITES as $p)<label><input type="radio" name="priorite" value="{{ $p }}" @checked(old('priorite', 'Normale') === $p)><span>{{ $p }}</span></label>@endforeach
      </fieldset>
      <div class="champs">
        <label>Confier à<select name="technicien_id"><option value="">Plus tard</option>@foreach ($techniciens as $t)<option value="{{ $t->id }}" @selected(old('technicien_id') == $t->id)>{{ $t->name }}</option>@endforeach</select></label>
        <label>Prévue le<input type="datetime-local" name="date_prevue" value="{{ old('date_prevue') }}"></label>
      </div>
      <p class="note">L'intervention est couverte (non facturée) si le client a un contrat de maintenance en vigueur ou si l'équipement est sous garantie. Le technicien est prévenu dès qu'elle lui est confiée.</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer le dépannage</button></div>
  </form>
</x-panneau>
@endif
@endsection
