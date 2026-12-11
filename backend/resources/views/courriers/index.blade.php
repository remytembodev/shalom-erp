{{-- Registre du courrier : vues, filtres, liste paginée, panneaux d'enregistrement. CourrierController::index. --}}
@extends('layouts.app')
@section('titre', 'Courrier')
@section('fil')<span>Secrétariat</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Courrier</span>@endsection
@section('contenu')
@php
  $u = auth()->user();
  $ecrire = $u->peut('courrier', 'w');
  $vue = request('vue');
  $base = request()->except(['page', 'vue']);
  $vues = [
    [null, 'Tous', $compteurs['tous']], ['entrants', 'Entrants', $compteurs['entrants']], ['sortants', 'Sortants', $compteurs['sortants']],
    ['a_traiter', 'En attente', $compteurs['a_traiter']], ['mes', 'Qui me sont confiés', $compteurs['mes']],
  ];
  if ($compteurs['service'] !== null) $vues[] = ['service', 'Mon service', $compteurs['service']];
  if ($compteurs['accuses'] || $vue === 'accuses') $vues[] = ['accuses', 'Accusés de réception attendus', $compteurs['accuses']];
  $filtres = array_filter([
    'type' => request('type') ? 'Type : '.request('type') : null,
    'responsable' => request('responsable') ? 'Responsable : '.($utilisateurs->firstWhere('id', request('responsable'))?->name ?? '?') : null,
    'service' => request('service') ? 'Service : '.($departements->firstWhere('id', request('service'))?->nom ?? '?') : null,
    'du' => request('du') ? 'Depuis le '.jour(request('du')) : null,
    'au' => request('au') ? "Jusqu'au ".jour(request('au')) : null,
  ]);
  $sans = fn ($cle) => '/courriers?'.http_build_query(request()->except(['page', $cle]));
  $tonStatut = ['À traiter' => 'alerte', 'En cours' => 'marque', 'Traité' => 'ok', 'Classé' => '', 'À envoyer' => 'alerte', 'Envoyé' => 'ok'];
@endphp
<div class="entete">
  <div><h1>Courrier</h1><p>Registre des courriers reçus et envoyés.</p></div>
  <div class="actions">
    <a class="btn clair" href="/courriers?{{ http_build_query(request()->query() + ['format' => 'csv']) }}"><x-icone nom="telecharger" taille="17" />Exporter le registre</a>
    @if ($ecrire)
      <button type="button" class="btn clair" data-ouvrir="courrier-sortant"><x-icone nom="fleche" taille="17" />Courrier sortant</button>
      <button type="button" class="btn or" data-ouvrir="courrier-entrant"><x-icone nom="plus" taille="17" trait="2.25" />Courrier reçu</button>
    @endif
  </div>
</div>

<div class="carte liste">
  <nav class="vues" aria-label="Vues">
    @foreach ($vues as [$cle, $libelle, $n])
      <a href="/courriers?{{ http_build_query($base + ($cle ? ['vue' => $cle] : [])) }}" @if ($vue === $cle) aria-current="page" @endif>{{ $libelle }}<span class="n">{{ $n }}</span></a>
    @endforeach
  </nav>
  <form class="outils" method="get" role="search">
    @foreach (request()->only(['vue', 'type', 'responsable', 'service', 'du', 'au']) as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Numéro, objet, correspondant, référence"></label>
    <details class="deroulant filtres">
      <summary class="btn clair"><x-icone nom="filtre" taille="16" />Filtres @if (count($filtres))<span class="badge marque">{{ count($filtres) }}</span>@endif</summary>
      <div class="deroulant-panneau">
        <label>Type<select name="type"><option value="">Tous</option>@foreach (\App\Models\Courrier::TYPES as $t)<option @selected(request('type') === $t)>{{ $t }}</option>@endforeach</select></label>
        @if ($departements->isNotEmpty())<label>Service<select name="service"><option value="">Tous</option>@foreach ($departements as $d)<option value="{{ $d->id }}" @selected(request('service') == $d->id)>{{ $d->nom }}</option>@endforeach</select></label>@endif
        <label>Responsable<select name="responsable"><option value="">Tous</option>@foreach ($utilisateurs as $x)<option value="{{ $x->id }}" @selected(request('responsable') == $x->id)>{{ $x->name }}</option>@endforeach</select></label>
        <div class="deux-champs"><label>Du<input type="date" name="du" value="{{ request('du') }}"></label><label>Au<input type="date" name="au" value="{{ request('au') }}"></label></div>
        <div class="actions fin" style="margin-top:16px"><a class="btn clair petit" href="/courriers">Réinitialiser</a><button class="btn clair petit">Appliquer</button></div>
      </div>
    </details>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  @if (count($filtres) || request('q'))
  <div class="filtres-pastilles" aria-label="Filtres actifs">
    @if (request('q'))<span class="pastille-filtre">« {{ request('q') }} »<a href="{{ $sans('q') }}" aria-label="Retirer la recherche"><x-icone nom="croix" taille="14" /></a></span>@endif
    @foreach ($filtres as $cle => $texte)<span class="pastille-filtre">{{ $texte }}<a href="{{ $sans($cle) }}" aria-label="Retirer le filtre {{ $texte }}"><x-icone nom="croix" taille="14" /></a></span>@endforeach
    <a class="lien-discret" href="/courriers?{{ http_build_query(request()->only(['vue'])) }}">Tout effacer</a>
  </div>
  @endif
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Numéro</th><th>Date</th><th>Correspondant</th><th>Objet</th><th>Service / responsable</th><th>Statut</th></tr></thead>
    <tbody>
    @forelse ($courriers as $c)
    <tr data-href="/courriers/{{ $c->id }}">
      <td data-valeur="{{ $c->numero }}" style="white-space:nowrap">
        <span class="sens-courrier {{ $c->sens }}" title="{{ $c->sens === 'entrant' ? 'Courrier reçu' : 'Courrier envoyé' }}"><x-icone :nom="$c->sens === 'entrant' ? 'telecharger' : 'televerser'" taille="15" /></span>
        <a href="/courriers/{{ $c->id }}"><b>{{ $c->numero }}</b></a>
      </td>
      <td data-valeur="{{ $c->date->format('Ymd') }}" style="white-space:nowrap">{{ jour($c->date) }}</td>
      <td>{{ $c->nomCorrespondant() }}@if ($c->reference_externe)<div class="note">Réf. {{ $c->reference_externe }}</div>@endif</td>
      <td>
        @if ($c->confidentiel)<span class="badge" title="Confidentiel"><x-icone nom="cadenas" taille="12" /> Confidentiel</span>@endif
        @if ($c->priorite === 'Urgente')<span class="badge danger">Urgent</span>@endif
        {{ $c->objet }}<div class="note">{{ $c->type }}@if ($c->fichier) · copie jointe @endif @if ($c->reponses_count) · <b>{{ $c->sens === 'sortant' ? 'réponse reçue' : 'répondu' }}</b>@endif</div>
      </td>
      <td>@if ($c->responsable)<div class="cellule-nom" style="min-width:0"><x-initiales :nom="$c->responsable->name" /><span>{{ $c->responsable->name }}@if ($c->departement)<small>{{ $c->departement->nom }}</small>@endif</span></div>@elseif ($c->departement){{ $c->departement->nom }}@else<span class="note">—</span>@endif</td>
      <td>
        <span class="badge {{ $tonStatut[$c->statut] ?? '' }}">{{ $c->statut }}</span>
        @if ($c->enRetard())<div><span class="badge danger">{{ $c->sens === 'sortant' ? 'Envoi en retard' : 'Réponse en retard' }}</span></div>@elseif ($c->enAttente() && $c->echeance)<div class="note">avant le {{ jour($c->echeance) }}</div>@endif
        @if ($c->accuseAttendu())<div class="note">Accusé de réception attendu</div>@elseif ($c->sens === 'sortant' && $c->accuse_le)<div class="note">Reçu le {{ jour($c->accuse_le) }}</div>@endif
      </td>
    </tr>
    @empty
    <tr data-fixe><td colspan="6">
      <x-vide icone="courriel" titre="Aucun courrier" texte="Enregistrez chaque courrier reçu ou envoyé : il reçoit un numéro et peut être confié à un collaborateur.">
        @if ($ecrire && ! request()->hasAny(['q', 'type', 'du', 'au', 'responsable']))<button type="button" class="btn clair petit" data-ouvrir="courrier-entrant">Enregistrer un courrier reçu</button>@endif
      </x-vide>
    </td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $courriers->firstItem() ?? 0 }} à {{ $courriers->lastItem() ?? 0 }} sur {{ $courriers->total() }}</span><div class="pagination">{{ $courriers->links('_pages') }}</div></div>
</div>

@if ($ecrire)
  {{-- ?nouveau=sortant&tiers=12 (depuis la fiche d'un client) : le panneau s'ouvre avec la fiche déjà choisie --}}
  @include('courriers._formulaire', ['id' => 'courrier-entrant', 'sens' => 'entrant', 'ouvrir' => request('nouveau') === 'entrant'])
  @include('courriers._formulaire', ['id' => 'courrier-sortant', 'sens' => 'sortant', 'ouvrir' => request('nouveau') === 'sortant'])
@endif
@endsection
