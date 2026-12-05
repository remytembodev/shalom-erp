{{-- Parc d'équipements installés chez les clients : recherche (n° de série, client), garanties, ajout. ParcController::equipements. --}}
@extends('layouts.app')
@section('titre', "Parc d'équipements")
@section('fil')<a href="/maintenance">Maintenance</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Parc d'équipements</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('maintenance', 'w'); $client = request('client') ? \App\Models\Tiers::find(request('client')) : null; @endphp
<div class="entete">
  <div><h1>Parc d'équipements</h1><p>Ce qui est installé chez chaque client : numéro de série, emplacement, garantie et historique des interventions.</p></div>
  @if ($ecrire)<div class="actions"><button type="button" class="btn or" data-ouvrir="nouvel-equipement"><x-icone nom="plus" taille="17" trait="2.25" />Ajouter un équipement</button></div>@endif
</div>
@include('maintenance._onglets')

<div class="carte liste">
  <nav class="vues" aria-label="Filtres">
    <a href="/maintenance/equipements" @if (! request('garantie') && ! $client) aria-current="page" @endif>Tout le parc</a>
    <a href="/maintenance/equipements?garantie=fin" @if (request('garantie') === 'fin') aria-current="page" @endif>Garantie finissant sous 60 jours</a>
    @if ($client)<a href="/maintenance/equipements?client={{ $client->id }}" aria-current="page">{{ $client->nom }}</a>@endif
  </nav>
  <form class="outils" method="get" role="search">
    @if ($client)<input type="hidden" name="client" value="{{ $client->id }}">@endif
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ $q }}" placeholder="Désignation, n° de série, marque, emplacement, client"></label>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Équipement</th><th>Client</th><th>N° de série</th><th>Posé le</th><th>Garantie</th><th>Contrat</th><th>État</th></tr></thead>
    <tbody>
    @forelse ($equipements as $e)
    <tr data-href="/maintenance/equipements/{{ $e->id }}">
      <td><a href="/maintenance/equipements/{{ $e->id }}"><b style="font-weight:600">{{ $e->designation }}</b></a><div class="note">{{ implode(' ', array_filter([$e->marque, $e->modele])) }}@if ($e->emplacement) · {{ $e->emplacement }}@endif</div></td>
      <td>{{ $e->tiers->nom }}</td>
      <td style="font-family:ui-monospace,monospace;font-size:.85rem">{{ $e->numero_serie ?: '—' }}</td>
      <td data-valeur="{{ $e->date_pose?->format('Ymd') }}">{{ $e->date_pose ? jour($e->date_pose) : '—' }}</td>
      <td data-valeur="{{ $e->fin_garantie?->format('Ymd') }}">@if ($e->fin_garantie)<span class="badge {{ $e->sousGarantie() ? 'ok' : '' }}">{{ $e->sousGarantie() ? "jusqu'au ".jour($e->fin_garantie) : 'terminée' }}</span>@else — @endif</td>
      <td>@if ($e->contrat)<a href="/maintenance/contrats/{{ $e->contrat_id }}">{{ $e->contrat->reference }}</a>@else — @endif</td>
      <td><span class="badge {{ ['En service' => 'ok', 'En panne' => 'danger'][$e->statut] ?? '' }}">{{ $e->statut }}</span></td>
    </tr>
    @empty
    <tr data-fixe><td colspan="7"><x-vide icone="outil" titre="Aucun équipement" texte="Enregistrez ce que vous installez chez vos clients : vous retrouverez chaque appareil par son numéro de série, avec sa garantie et ses dépannages.">
      @if ($ecrire)<button type="button" class="btn clair petit" data-ouvrir="nouvel-equipement">Ajouter un équipement</button>@endif
    </x-vide></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $equipements->firstItem() ?? 0 }} à {{ $equipements->lastItem() ?? 0 }} sur {{ $equipements->total() }}</span><div class="pagination">{{ $equipements->links('_pages') }}</div></div>
</div>

@if ($ecrire)
<x-panneau id="nouvel-equipement" titre="Ajouter un équipement au parc">
  <form method="post" action="/maintenance/equipements">@csrf<input type="hidden" name="_panneau" value="nouvel-equipement">
    <div class="champs-panneau">
      <label>Client<x-choix-distant name="tiers_id" liste="tiers" :valeur="old('tiers_id', $client?->id)" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : $client?->nom" placeholder="Tapez le nom du client" required /></label>
      <label>Désignation<input name="designation" value="{{ old('designation') }}" required placeholder="Ex. : caméra dôme 4 MP, enregistreur 16 voies"></label>
      <div class="champs">
        <label>Marque<input name="marque" value="{{ old('marque') }}"></label>
        <label>Modèle<input name="modele" value="{{ old('modele') }}"></label>
        <label>N° de série<input name="numero_serie" value="{{ old('numero_serie') }}"></label>
        <label>Emplacement<input name="emplacement" value="{{ old('emplacement') }}" placeholder="Ex. : hall d'entrée"></label>
        <label>Posé le<input type="date" name="date_pose" value="{{ old('date_pose', today()->toDateString()) }}"></label>
        <label>Fin de garantie<input type="date" name="fin_garantie" value="{{ old('fin_garantie', today()->addYear()->toDateString()) }}"></label>
      </div>
      <label>Notes<textarea name="notes" rows="2" placeholder="Identifiants d'accès à ne pas noter ici : seulement des remarques techniques">{{ old('notes') }}</textarea></label>
      <p class="note">Pour le rattacher à un contrat, ouvrez ensuite la fiche du contrat ou de l'équipement.</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Ajouter</button></div>
  </form>
</x-panneau>
@endif
@endsection
