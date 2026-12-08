{{-- Fiche article : quantité, mouvements, consommation par projet. StockController::show ($a). --}}
@extends('layouts.app')
@section('titre', $a->nom)
@section('fil')<a href="/stock">Stock</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $a->nom }}</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('stock', 'w'); $couts = auth()->user()->peut('couts_stock'); @endphp

<section class="identite">
  <x-initiales :nom="$a->nom" taille="grand" />
  <div class="qui">
    <h1>{{ $a->nom }}
      @if (! $a->actif)<span class="badge">Inactif</span>@elseif ($a->enRupture())<span class="badge danger">Rupture</span>@elseif ($a->sousSeuil())<span class="badge alerte">Sous le seuil</span>@else<span class="badge ok">Disponible</span>@endif</h1>
    <p>{{ $a->reference }} · {{ $a->categorie }}{{ $a->emplacement ? ' · '.$a->emplacement : '' }}</p>
  </div>
  @if ($ecrire)
  <div class="actions">
    <button type="button" class="btn clair" data-ouvrir="modifier-article"><x-icone nom="crayon" taille="16" />Modifier</button>
    <details class="deroulant">
      <summary class="btn clair">Autre mouvement<x-icone nom="chevron" taille="15" trait="2" /></summary>
      <div class="deroulant-panneau etroit">
        <button type="button" class="deroulant-lien" data-ouvrir="retour"><x-icone nom="transfert" taille="17" />Retour de chantier</button>
        <button type="button" class="deroulant-lien" data-ouvrir="inventaire"><x-icone nom="liste" taille="17" />Inventaire</button>
      </div>
    </details>
    <button type="button" class="btn clair" data-ouvrir="sortie" @disabled($a->enRupture())><x-icone nom="televerser" taille="17" />Sortie</button>
    @if ($couts)<button type="button" class="btn or" data-ouvrir="entree"><x-icone nom="telecharger" taille="17" trait="2" />Entrée</button>@endif
  </div>
  @endif
</section>

<div class="kpis">
  <div class="kpi sombre"><p class="etiquette">En stock</p><div class="chiffre">{{ \App\Support\Stock::qte($a->quantite) }} <small>{{ $a->unite }}</small></div><span class="tendance neutre">{{ $a->seuil > 0 ? "seuil d'alerte : ".\App\Support\Stock::qte($a->seuil) : "pas de seuil d'alerte" }}</span></div>
  @if ($couts)
  <div class="kpi"><p class="etiquette">Coût moyen pondéré</p><div class="chiffre">{{ fmt($a->cmp) }} <small>USD</small></div><span class="tendance neutre">par {{ $a->unite }}</span></div>
  <div class="kpi"><p class="etiquette">Valeur en stock</p><div class="chiffre">{{ fmt($a->valeur()) }} <small>USD</small></div><span class="tendance neutre">quantité × coût moyen</span></div>
  @endif
</div>

<div class="deux">
  <section class="carte">
    <h2>Informations</h2>
    <dl class="lecture">
      <dt>Référence</dt><dd>{{ $a->reference }}</dd>
      <dt>Catégorie</dt><dd>{{ $a->categorie }}</dd>
      <dt>Unité</dt><dd>{{ $a->unite }}</dd>
      <dt>Emplacement</dt><dd @class(['absent' => ! $a->emplacement])>{{ $a->emplacement ?: 'Non renseigné' }}</dd>
      <dt>Description</dt><dd @class(['absent' => ! $a->description]) style="white-space:pre-line">{{ $a->description ?: 'Aucune' }}</dd>
    </dl>
  </section>
  <section class="carte">
    <h2>Utilisé sur les projets</h2>
    @forelse ($parProjet as $x)
      <p style="display:flex;justify-content:space-between;gap:12px;margin:0 0 10px">
        <span>@if ($x['projet'])<a href="/projets/{{ $x['projet']->id }}">{{ $x['projet']->nom }}</a>@else Projet supprimé @endif</span>
        <span class="note" style="white-space:nowrap">{{ \App\Support\Stock::qte($x['quantite']) }} {{ $a->unite }}@if ($couts) · <b>{{ fmt($x['valeur']) }} USD</b>@endif</span>
      </p>
    @empty
      <x-vide icone="mallette" titre="Aucune sortie vers un projet" texte="Les sorties liées à un projet apparaîtront ici, avec leur valeur." />
    @endforelse
  </section>
</div>

<section class="carte liste">
  <div class="outils" style="justify-content:space-between"><h2 style="margin:0">Historique des mouvements</h2><a class="btn clair petit" href="/stock/mouvements?article={{ $a->id }}">Journal complet<x-icone nom="fleche" taille="15" /></a></div>
  <div class="defile">
  <table>
    <thead><tr><th>Date</th><th>Mouvement</th><th class="n">Quantité</th>@if ($couts)<th class="n">Prix unitaire</th><th class="n">Valeur (USD)</th>@endif<th class="n">Stock après</th><th>Détail</th></tr></thead>
    <tbody>
    @forelse ($mouvements as $m)
      <tr>
        <td style="white-space:nowrap">{{ jour($m->date) }}</td>
        <td><span class="badge {{ ['entree' => 'ok', 'sortie' => 'marque', 'retour' => 'ok', 'inventaire' => 'alerte'][$m->type] ?? '' }}">{{ $m->libelleType() }}</span></td>
        <td class="n {{ $m->quantite >= 0 ? 'montant-entree' : 'montant-sortie' }}">{{ $m->quantite > 0 ? '+ ' : ($m->quantite < 0 ? '− ' : '') }}{{ \App\Support\Stock::qte(abs($m->quantite)) }}</td>
        @if ($couts)<td class="n">{{ fmt($m->prix_unitaire) }}</td>
        <td class="n">{{ fmt($m->valeur) }}</td>@endif
        <td class="n"><b>{{ \App\Support\Stock::qte($m->stock_apres) }}</b></td>
        <td>{{ collect([$m->projet ? 'Projet : '.$m->projet->nom : null, $m->tiers?->nom, $m->reference ? 'Bon '.$m->reference : null, $m->motif])->filter()->implode(' · ') ?: '—' }}<div class="note">{{ $m->user?->name }}</div></td>
      </tr>
    @empty
      <tr data-fixe><td colspan="7"><x-vide icone="liste" titre="Aucun mouvement" texte="Enregistrez une entrée pour constituer le stock de cet article." /></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  @if ($mouvements->hasPages())<div class="pied-liste"><span></span><div class="pagination">{{ $mouvements->links('_pages') }}</div></div>@endif
</section>

@if ($ecrire)
  @include('stock._article', ['id' => 'modifier-article', 'a' => $a])
  @if ($couts)@include('stock._mouvement', ['id' => 'entree', 'type' => 'entree', 'article' => $a])@endif
  @include('stock._mouvement', ['id' => 'sortie', 'type' => 'sortie', 'article' => $a])
  @include('stock._mouvement', ['id' => 'retour', 'type' => 'retour', 'article' => $a])
  @include('stock._mouvement', ['id' => 'inventaire', 'type' => 'inventaire', 'article' => $a])
@endif
@endsection
