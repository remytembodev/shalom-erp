{{-- Journal des mouvements de stock filtrable. StockController::mouvements. --}}
@extends('layouts.app')
@section('titre', 'Mouvements de stock')
@section('fil')<span>Opérations</span><span class="sep" aria-hidden="true">›</span><a href="/stock">Stock</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Mouvements</span>@endsection
@section('contenu')
@php
  $couts = auth()->user()->peut('couts_stock');
  $filtres = array_filter([
    'article' => request('article') ? 'Article : '.($articles->firstWhere('id', request('article'))?->nom ?? '?') : null,
    'type' => request('type') ? (\App\Models\MouvementStock::TYPES[request('type')] ?? request('type')) : null,
    'projet' => request('projet') ? 'Projet : '.($projetsTous->firstWhere('id', request('projet'))?->nom ?? '?') : null,
    'du' => request('du') ? 'Depuis le '.jour(request('du')) : null,
    'au' => request('au') ? "Jusqu'au ".jour(request('au')) : null,
  ]);
  $sans = fn ($cle) => '/stock/mouvements?'.http_build_query(request()->except(['page', $cle]));
@endphp
<div class="entete">
  <div><h1>Mouvements de stock</h1><p>Chaque entrée, sortie, retour ou inventaire, avec sa valeur au moment du mouvement.</p></div>
  <div class="actions"><a class="btn clair" href="/stock/mouvements?{{ http_build_query(request()->query() + ['format' => 'csv']) }}"><x-icone nom="telecharger" taille="17" />Exporter</a><button class="btn clair" data-imprimer>Imprimer / PDF</button></div>
</div>
@include('stock._onglets')
<div class="carte liste">
  <form class="outils no-print" method="get">
    <details class="deroulant filtres">
      <summary class="btn clair"><x-icone nom="filtre" taille="16" />Filtres @if (count($filtres))<span class="badge marque">{{ count($filtres) }}</span>@endif</summary>
      <div class="deroulant-panneau">
        <label>Article<select name="article"><option value="">Tous</option>@foreach ($articles as $x)<option value="{{ $x->id }}" @selected(request('article') == $x->id)>{{ $x->nom }} ({{ $x->reference }})</option>@endforeach</select></label>
        <label>Type<select name="type"><option value="">Tous</option>@foreach (\App\Models\MouvementStock::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label>Projet<select name="projet"><option value="">Tous</option>@foreach ($projetsTous as $p)<option value="{{ $p->id }}" @selected(request('projet') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <div class="deux-champs"><label>Du<input type="date" name="du" value="{{ request('du') }}"></label><label>Au<input type="date" name="au" value="{{ request('au') }}"></label></div>
        <div class="actions fin" style="margin-top:16px"><a class="btn clair petit" href="/stock/mouvements">Réinitialiser</a><button class="btn clair petit">Appliquer</button></div>
      </div>
    </details>
    <span class="note">{{ pluriel($mouvements->total(), 'mouvement(s)') }}</span>
  </form>
  @if (count($filtres))
  <div class="filtres-pastilles no-print" aria-label="Filtres actifs">
    @foreach ($filtres as $cle => $texte)<span class="pastille-filtre">{{ $texte }}<a href="{{ $sans($cle) }}" aria-label="Retirer le filtre {{ $texte }}"><x-icone nom="croix" taille="14" /></a></span>@endforeach
    <a class="lien-discret" href="/stock/mouvements">Tout effacer</a>
  </div>
  @endif
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Date</th><th>Article</th><th>Mouvement</th><th class="n">Quantité</th>@if ($couts)<th class="n">Valeur (USD)</th>@endif<th class="n">Stock après</th><th>Détail</th>@if ($admin = auth()->user()->estAdmin())<th data-sans-tri class="no-print"><span class="visuellement-cache">Actions</span></th>@endif</tr></thead>
    <tbody>
    @forelse ($mouvements as $m)
      <tr data-href="/stock/{{ $m->article_id }}" class="{{ $m->annule || $m->annule_de ? 'barre' : '' }}">
        <td data-valeur="{{ $m->date->format('Ymd') }}{{ str_pad($m->id, 8, '0', STR_PAD_LEFT) }}" style="white-space:nowrap">{{ jour($m->date) }}</td>
        <td><a href="/stock/{{ $m->article_id }}"><b style="font-weight:600">{{ $m->article->nom }}</b></a><div class="note">{{ $m->article->reference }}</div></td>
        <td><span class="badge {{ ['entree' => 'ok', 'sortie' => 'marque', 'retour' => 'ok', 'inventaire' => 'alerte'][$m->type] ?? '' }}">{{ $m->libelleType() }}</span>
          @if ($m->annule)<span class="badge danger">Annulé</span>@elseif ($m->annule_de)<span class="badge">Correction</span>@endif</td>
        <td class="n {{ $m->quantite >= 0 ? 'montant-entree' : 'montant-sortie' }}" data-valeur="{{ $m->quantite }}">{{ $m->quantite > 0 ? '+ ' : ($m->quantite < 0 ? '− ' : '') }}{{ \App\Support\Stock::qte(abs($m->quantite)) }} <span class="note">{{ $m->article->unite }}</span></td>
        @if ($couts)<td class="n" data-valeur="{{ $m->valeur }}">{{ fmt($m->valeur) }}</td>@endif
        <td class="n" data-valeur="{{ $m->stock_apres }}">{{ \App\Support\Stock::qte($m->stock_apres) }}</td>
        <td>{{ collect([$m->projet ? 'Projet : '.$m->projet->nom : null, $m->tiers?->nom, $m->reference ? 'Bon '.$m->reference : null, $m->motif])->filter()->implode(' · ') ?: '—' }}<div class="note">{{ $m->user?->name }}</div></td>
        @if ($admin)
        <td class="actions-ligne no-print">
          @unless ($m->annule)
          {{-- Administrateur : annuler un mouvement (ou une correction, ce qui rétablit le mouvement d'origine) --}}
          <details class="deroulant">
            <summary class="btn-icone" aria-label="Actions pour le mouvement {{ $m->id }}"><x-icone nom="points" taille="18" trait="2" /></summary>
            <div class="deroulant-panneau" style="width:260px">
              <form method="post" action="/stock/mouvements/{{ $m->id }}/annuler" style="padding:6px">@csrf
                <label style="font-size:.76rem">{{ $m->annule_de ? 'Annuler cette correction' : 'Annuler le mouvement' }}<input name="motif" placeholder="Motif" required style="min-height:36px"></label>
                <button class="btn danger petit" style="width:100%;margin-top:6px">{{ $m->annule_de ? 'Rétablir le mouvement d\'origine' : 'Annuler le mouvement' }}</button>
              </form>
            </div>
          </details>
          @endunless
        </td>
        @endif
      </tr>
    @empty
      <tr data-fixe><td colspan="8"><x-vide icone="liste" titre="Aucun mouvement" texte="Aucun mouvement ne correspond à ces filtres." /></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste no-print"><span>{{ $mouvements->firstItem() ?? 0 }} à {{ $mouvements->lastItem() ?? 0 }} sur {{ $mouvements->total() }}</span><div class="pagination">{{ $mouvements->links('_pages') }}</div></div>
</div>
@endsection
