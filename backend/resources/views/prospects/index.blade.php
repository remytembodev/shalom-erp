{{-- Liste des prospects et clients : filtres, compteurs, import, nouvelle fiche. ProspectController::index ($tiers). --}}
@extends('layouts.app')
@section('titre', 'Prospects et clients')
@section('fil')<span>Commercial</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Prospects et clients</span>@endsection
@section('contenu')
@php
  $ecrire = auth()->user()->peut('prospects', 'w');
  $base = request()->except(['page', 'type', 'a_relancer']);
  $vues = [
    ['Tous', [], array_sum(array_intersect_key($compteurs, array_flip(['prospect', 'client', 'fournisseur'])))],
    ['Prospects', ['type' => 'prospect'], $compteurs['prospect'] ?? 0],
    ['Clients', ['type' => 'client'], $compteurs['client'] ?? 0],
    ['Fournisseurs', ['type' => 'fournisseur'], $compteurs['fournisseur'] ?? 0],
    ['À relancer', ['a_relancer' => 1], $compteurs['a_relancer']],
  ];
  $vueActive = fn ($p) => (request('type') ?: null) === ($p['type'] ?? null) && request()->boolean('a_relancer') === ! empty($p['a_relancer']);
  $filtres = array_filter([
    'commercial' => request('commercial') ? 'Commercial : '.($commerciaux->firstWhere('id', request('commercial'))?->name ?? '?') : null,
    'secteur' => request('secteur') ? 'Secteur : '.request('secteur') : null,
    'origine' => request('origine') ? 'Origine : '.request('origine') : null,
    'du' => request('du') ? 'Créé depuis le '.jour(request('du')) : null,
    'au' => request('au') ? "Créé jusqu'au ".jour(request('au')) : null,
  ]);
  $sans = fn ($cle) => '/prospects?'.http_build_query(request()->except(['page', $cle]));
@endphp
<div class="entete">
  <div><h1>Prospects et clients</h1><p>{{ pluriel($tiers->total(), 'fiche(s) affichée(s)') }}</p></div>
  <div class="actions">
    @if ($ecrire)<button type="button" class="btn clair" data-ouvrir="importer"><x-icone nom="televerser" taille="18" />Importer</button>@endif
    <a class="btn clair" href="/prospects/export?{{ http_build_query(request()->query()) }}"><x-icone nom="telecharger" taille="18" />Exporter</a>
    @if ($ecrire)<a class="btn or" href="/prospects/nouveau" data-ouvrir="nouveau-prospect"><x-icone nom="plus" taille="18" trait="2.25" />Nouveau prospect</a>@endif
  </div>
</div>

<div class="carte liste">
  <nav class="vues" aria-label="Vues">
    @foreach ($vues as [$libelle, $params, $n])
      <a href="/prospects?{{ http_build_query($base + $params) }}" @if ($vueActive($params)) aria-current="page" @endif>{{ $libelle }}<span class="n">{{ $n }}</span></a>
    @endforeach
  </nav>
  <form class="outils" method="get" role="search">
    @foreach (request()->only(['type', 'a_relancer', 'commercial', 'secteur', 'origine', 'du', 'au']) as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Nom, contact, téléphone, e-mail"></label>
    <details class="deroulant filtres">
      <summary class="btn clair"><x-icone nom="filtre" taille="16" />Filtres @if (count($filtres))<span class="badge marque">{{ count($filtres) }}</span>@endif</summary>
      <div class="deroulant-panneau">
        <label>Commercial<select name="commercial"><option value="">Tous</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(request('commercial') == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
        <label>Secteur<select name="secteur"><option value="">Tous</option>@foreach ($secteurs as $s)<option @selected(request('secteur') === $s)>{{ $s }}</option>@endforeach</select></label>
        <label>Origine<select name="origine"><option value="">Toutes</option>@foreach (\App\Models\Tiers::ORIGINES as $o)<option @selected(request('origine') === $o)>{{ $o }}</option>@endforeach</select></label>
        <div class="deux-champs"><label>Créé du<input type="date" name="du" value="{{ request('du') }}"></label><label>au<input type="date" name="au" value="{{ request('au') }}"></label></div>
        <div class="actions fin" style="margin-top:16px"><a class="btn clair petit" href="/prospects">Réinitialiser</a><button class="btn clair petit">Appliquer</button></div>
      </div>
    </details>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  @if (count($filtres) || request('q'))
  <div class="filtres-pastilles" aria-label="Filtres actifs">
    @if (request('q'))<span class="pastille-filtre">« {{ request('q') }} »<a href="{{ $sans('q') }}" aria-label="Retirer la recherche"><x-icone nom="croix" taille="14" /></a></span>@endif
    @foreach ($filtres as $cle => $texte)
      <span class="pastille-filtre">{{ $texte }}<a href="{{ $sans($cle) }}" aria-label="Retirer le filtre {{ $texte }}"><x-icone nom="croix" taille="14" /></a></span>
    @endforeach
    <a class="lien-discret" href="/prospects?{{ http_build_query(request()->only(['type', 'a_relancer'])) }}">Tout effacer</a>
  </div>
  @endif
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Nom</th><th>Statut</th><th>Contact</th><th>Prochaine action</th><th>Secteur</th><th>Commercial</th><th data-sans-tri><span class="visuellement-cache">Actions</span></th></tr></thead>
    <tbody>
    @forelse ($tiers as $t)
    @php $prochaine = $t->relances->first(); $wa = preg_replace('/\D+/', '', (string) $t->telephone); @endphp
    <tr data-href="/prospects/{{ $t->id }}">
      <td data-valeur="{{ $t->nom }}"><div class="cellule-nom"><x-initiales :nom="$t->nom" /><span><a href="/prospects/{{ $t->id }}">{{ $t->nom }}</a>@if ($t->origine)<small>{{ $t->origine }}</small>@endif</span></div></td>
      <td><span class="badge {{ $t->type === 'client' ? 'ok' : ($t->type === 'prospect' ? 'marque' : '') }}">{{ ucfirst($t->type) }}</span></td>
      <td>{{ $t->contact ?: '—' }}@if ($t->telephone)<div class="note" style="font-variant-numeric:tabular-nums">{{ $t->telephone }}</div>@endif</td>
      <td data-valeur="{{ $prochaine?->echeance?->format('Ymd') ?? '99999999' }}">
        @if ($prochaine)
          {{ $prochaine->libelle }}
          <div>@if ($prochaine->enRetard())<span class="badge danger">En retard · {{ jour($prochaine->echeance) }}</span>@elseif ($prochaine->echeance->isToday())<span class="badge alerte">Aujourd'hui</span>@else<span class="note">{{ jour($prochaine->echeance) }}</span>@endif</div>
        @else <span class="note">Aucune</span>
        @endif
      </td>
      <td>{{ $t->secteur ?: '—' }}</td>
      <td>{{ $t->commercial?->name ?? '—' }}</td>
      <td class="actions-ligne">
        <details class="deroulant">
          <summary class="btn-icone" aria-label="Actions pour {{ $t->nom }}"><x-icone nom="points" taille="18" trait="2" /></summary>
          <div class="deroulant-panneau">
            <a class="deroulant-lien" href="/prospects/{{ $t->id }}"><x-icone nom="oeil" taille="17" />Ouvrir la fiche</a>
            @if ($t->telephone)<a class="deroulant-lien" href="tel:{{ $t->telephone }}"><x-icone nom="telephone" taille="17" />Appeler</a>@endif
            @if (strlen($wa) >= 9)<a class="deroulant-lien" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener"><x-icone nom="message" taille="17" />WhatsApp</a>@endif
            @if ($t->email)<a class="deroulant-lien" href="mailto:{{ $t->email }}"><x-icone nom="courriel" taille="17" />Écrire un e-mail</a>@endif
          </div>
        </details>
      </td>
    </tr>
    @empty
    <tr data-fixe><td colspan="7">
      <x-vide icone="personnes" titre="Aucune fiche ne correspond" texte="Modifiez la recherche ou les filtres, ou créez une nouvelle fiche.">
        @if (count($filtres) || request('q'))<a class="btn clair petit" href="/prospects">Effacer les filtres</a>@elseif ($ecrire)<a class="btn clair petit" href="/prospects/nouveau" data-ouvrir="nouveau-prospect">Nouveau prospect</a>@endif
      </x-vide>
    </td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $tiers->firstItem() ?? 0 }} à {{ $tiers->lastItem() ?? 0 }} sur {{ $tiers->total() }}</span><div class="pagination">{{ $tiers->links('_pages') }}</div></div>
</div>

@if ($ecrire)
<x-panneau id="nouveau-prospect" titre="Nouveau prospect">
  <form method="post" action="/prospects">@csrf<input type="hidden" name="_panneau" value="nouveau-prospect">
    <div class="champs-panneau">@include('prospects._champs', ['t' => new \App\Models\Tiers(['type' => 'prospect'])])
      <p class="note">Si une fiche existe déjà avec le même nom, téléphone ou e-mail, Ekenge Pilote vous le signalera avant de créer un doublon.</p></div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer la fiche</button></div>
  </form>
</x-panneau>
<x-panneau id="importer" titre="Importer des prospects">
  <form method="post" action="/prospects/import" enctype="multipart/form-data">@csrf<input type="hidden" name="_panneau" value="importer">
    <div class="champs-panneau">
      <p class="note">Enregistrez votre tableau Excel au format CSV. Colonnes attendues, dans cet ordre : nom ; contact ; téléphone ; e-mail ; adresse ; secteur ; origine. Les doublons sont ignorés.</p>
      <label>Fichier CSV<input type="file" name="fichier" accept=".csv,text/csv" data-aide="Fichier .csv · séparateur point-virgule" required></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Importer</button></div>
  </form>
</x-panneau>
@endif
@endsection
