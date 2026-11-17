{{-- Liste des articles et indicateurs ; prix et valeur seulement avec le droit couts_stock. StockController::index. --}}
@extends('layouts.app')
@section('titre', 'Stock')
@section('fil')<span>Opérations</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Stock</span>@endsection
@section('contenu')
@php
  $ecrire = auth()->user()->peut('stock', 'w');
  $couts = auth()->user()->peut('couts_stock');
  $vue = request('vue');
  $base = request()->except(['page', 'vue']);
  $vues = [[null, 'Tous', $compteurs['tous']], ['alerte', 'Sous le seuil', $compteurs['alerte']], ['rupture', 'En rupture', $compteurs['rupture']], ['inactifs', 'Inactifs', $compteurs['inactifs']]];
  $sans = fn ($cle) => '/stock?'.http_build_query(request()->except(['page', $cle]));
@endphp
<div class="entete">
  <div><h1>Stock</h1><p>Quantités disponibles par article.</p></div>
  @if ($ecrire)
  <div class="actions">
    <button type="button" class="btn clair" data-ouvrir="nouvel-article"><x-icone nom="plus" taille="17" />Nouvel article</button>
    <button type="button" class="btn clair" data-ouvrir="sortie-globale"><x-icone nom="televerser" taille="17" />Sortie</button>
    @if ($couts)<button type="button" class="btn or" data-ouvrir="entree-globale"><x-icone nom="telecharger" taille="17" trait="2" />Entrée en stock</button>@endif
  </div>
  @endif
</div>
@include('stock._onglets')

<div class="kpis">
  @if ($couts)<div class="kpi sombre"><p class="etiquette">Valeur du stock</p><div class="chiffre">{{ fmt($kpi['valeur']) }} <small>USD</small></div><span class="tendance neutre">{{ $kpi['nombre'] }} article(s) actif(s)</span></div>
  @else<div class="kpi sombre"><p class="etiquette">Articles actifs</p><div class="chiffre">{{ $kpi['nombre'] }}</div><span class="tendance neutre">en stock ou à commander</span></div>@endif
  <a class="kpi" href="/stock?vue=alerte" style="text-decoration:none;color:inherit"><p class="etiquette">Sous le seuil d'alerte</p><div class="chiffre">{{ $kpi['alerte'] }}</div><span class="tendance {{ $kpi['alerte'] ? 'mauvais' : 'neutre' }}">{{ $kpi['alerte'] ? 'à réapprovisionner' : 'aucun article' }}</span></a>
  <a class="kpi" href="/stock?vue=rupture" style="text-decoration:none;color:inherit"><p class="etiquette">En rupture</p><div class="chiffre">{{ $kpi['rupture'] }}</div><span class="tendance {{ $kpi['rupture'] ? 'mauvais' : 'neutre' }}">{{ $kpi['rupture'] ? 'stock à zéro' : 'aucune rupture' }}</span></a>
  @if ($couts)<a class="kpi" href="/stock/mouvements?du={{ today()->startOfMonth()->toDateString() }}" style="text-decoration:none;color:inherit"><p class="etiquette">Ce mois</p><div class="chiffre" style="font-size:1.15rem">+ {{ fmt($kpi['entrees_mois']) }} <small>entrées</small></div><span class="tendance neutre">− {{ fmt($kpi['sorties_mois']) }} $ sortis vers les chantiers</span></a>@endif
</div>

<div class="carte liste">
  <nav class="vues" aria-label="Vues">
    @foreach ($vues as [$cle, $libelle, $n])
      <a href="/stock?{{ http_build_query($base + ($cle ? ['vue' => $cle] : [])) }}" @if ($vue === $cle) aria-current="page" @endif>{{ $libelle }}<span class="n">{{ $n }}</span></a>
    @endforeach
  </nav>
  <form class="outils" method="get" role="search">
    @if ($vue)<input type="hidden" name="vue" value="{{ $vue }}">@endif
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Désignation, référence, emplacement"></label>
    <label style="flex:0 1 240px"><span class="visuellement-cache">Catégorie</span><select name="categorie" style="margin:0" onchange="this.form.submit()"><option value="">Toutes les catégories</option>@foreach (\App\Models\Article::CATEGORIES as $c)<option @selected(request('categorie') === $c)>{{ $c }}</option>@endforeach</select></label>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  @if (request('q') || request('categorie'))
  <div class="filtres-pastilles" aria-label="Filtres actifs">
    @if (request('q'))<span class="pastille-filtre">« {{ request('q') }} »<a href="{{ $sans('q') }}" aria-label="Retirer la recherche"><x-icone nom="croix" taille="14" /></a></span>@endif
    @if (request('categorie'))<span class="pastille-filtre">{{ request('categorie') }}<a href="{{ $sans('categorie') }}" aria-label="Retirer le filtre"><x-icone nom="croix" taille="14" /></a></span>@endif
  </div>
  @endif
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Article</th><th>Catégorie</th><th class="n">En stock</th><th class="n">Seuil</th>@if ($couts)<th class="n">Coût moyen</th><th class="n">Valeur (USD)</th>@endif<th>Emplacement</th></tr></thead>
    <tbody>
    @forelse ($articles as $a)
    <tr data-href="/stock/{{ $a->id }}">
      <td data-valeur="{{ $a->nom }}"><div class="cellule-nom"><x-initiales :nom="$a->nom" /><span><a href="/stock/{{ $a->id }}">{{ $a->nom }}</a><small>{{ $a->reference }}</small></span></div></td>
      <td>{{ $a->categorie }}</td>
      <td class="n" data-valeur="{{ $a->quantite }}">
        <b>{{ \App\Support\Stock::qte($a->quantite) }}</b> <span class="note">{{ $a->unite }}</span>
        @if ($a->enRupture())<div><span class="badge danger">Rupture</span></div>@elseif ($a->sousSeuil())<div><span class="badge alerte">Sous le seuil</span></div>@endif
      </td>
      <td class="n note" data-valeur="{{ $a->seuil }}">{{ $a->seuil > 0 ? \App\Support\Stock::qte($a->seuil) : '—' }}</td>
      @if ($couts)<td class="n" data-valeur="{{ $a->cmp }}">{{ fmt($a->cmp) }}</td>
      <td class="n" data-valeur="{{ $a->valeur() }}">{{ fmt($a->valeur()) }}</td>@endif
      <td>{{ $a->emplacement ?: '—' }}</td>
    </tr>
    @empty
    <tr data-fixe><td colspan="{{ $couts ? 7 : 5 }}">
      <x-vide icone="boite" titre="Aucun article" texte="Créez vos articles (caméras, câbles, consommables…) avec leur stock de départ.">
        @if ($ecrire && ! request()->hasAny(['q', 'categorie', 'vue']))<button type="button" class="btn clair petit" data-ouvrir="nouvel-article">Créer un article</button>@endif
      </x-vide>
    </td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $articles->firstItem() ?? 0 }} à {{ $articles->lastItem() ?? 0 }} sur {{ $articles->total() }}</span><div class="pagination">{{ $articles->links('_pages') }}</div></div>
</div>

@if ($ecrire)
  @include('stock._article', ['id' => 'nouvel-article'])
  @if ($couts)@include('stock._mouvement', ['id' => 'entree-globale', 'type' => 'entree'])@endif
  @include('stock._mouvement', ['id' => 'sortie-globale', 'type' => 'sortie'])
@endif
@endsection
