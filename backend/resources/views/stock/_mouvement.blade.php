{{-- Panneau de mouvement de stock ($type : entree, sortie, retour, inventaire), pour un article fixé ou à rechercher. --}}
@php
  // Panneau de mouvement de stock. $article : article fixé (fiche) ; sinon on le choisit dans la liste $tousArticles.
  $article = $article ?? null;
  $ancien = old('_panneau') === $id;
  $val = fn ($cle, $defaut = null) => $ancien ? old($cle, $defaut) : $defaut;
  $titres = ['entree' => 'Entrée en stock', 'sortie' => 'Sortie de stock', 'retour' => 'Retour de chantier', 'inventaire' => 'Inventaire'];
  $boutons = ['entree' => "Enregistrer l'entrée", 'sortie' => 'Enregistrer la sortie', 'retour' => 'Enregistrer le retour', 'inventaire' => "Enregistrer l'inventaire"];
@endphp
<x-panneau :id="$id" :titre="$titres[$type].($article ? ' · '.$article->nom : '')">
  <form method="post" action="{{ $article ? '/stock/'.$article->id.'/mouvements' : '/stock/mouvements' }}">@csrf
    <input type="hidden" name="_panneau" value="{{ $id }}"><input type="hidden" name="type" value="{{ $type }}">
    <div class="champs-panneau">
      @if ($article)
        <p class="encart-stock">En stock : <b>{{ \App\Support\Stock::qte($article->quantite) }} {{ $article->unite }}</b>@if (auth()->user()->peut('couts_stock')) · coût moyen {{ fmt($article->cmp) }} $@endif</p>
      @else
        <label>Article<x-choix-distant name="article_id" liste="articles" :valeur="$val('article_id')" :libelle="$val('article_id') ? \App\Models\Article::find($val('article_id'))?->nom : null" placeholder="Tapez un nom ou une référence" required /></label>
      @endif
      <div class="champs">
        <label>{{ $type === 'inventaire' ? 'Quantité comptée' : 'Quantité' }}<input name="quantite" value="{{ $val('quantite') }}" inputmode="decimal" required placeholder="0" style="font-size:1.1rem;font-weight:700"></label>
        @if ($type === 'entree')<label>Prix d'achat unitaire (USD)<input name="prix_unitaire" value="{{ $val('prix_unitaire') }}" inputmode="decimal" required placeholder="0,00"></label>@endif
      </div>
      <label>Date<input type="date" name="date" value="{{ $val('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" data-raccourcis required></label>
      @if ($type === 'entree')
        <label>Fournisseur<x-choix-distant name="tiers_id" liste="fournisseurs" :valeur="$val('tiers_id')" :libelle="$val('tiers_id') ? \App\Models\Tiers::find($val('tiers_id'))?->nom : null" placeholder="Tapez le nom du fournisseur" /></label>
        <label>N° de bon de livraison ou de facture<input name="reference" value="{{ $val('reference') }}" placeholder="Ex. : BL-2026-014"></label>
      @elseif ($type === 'sortie' || $type === 'retour')
        <label>Projet {{ $type === 'retour' ? "d'où revient le matériel" : 'qui utilise le matériel' }}<select name="projet_id" @if ($type === 'retour') required @endif><option value="">{{ $type === 'retour' ? 'Choisir un projet…' : 'Aucun (usage interne)' }}</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected($val('projet_id') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <label>N° de bon<input name="reference" value="{{ $val('reference') }}" placeholder="Ex. : BL-2026-014"></label>
      @endif
      <label>{{ $type === 'inventaire' ? "Raison de l'écart" : 'Motif' }}<input name="motif" value="{{ $val('motif') }}" @if ($type === 'inventaire') required placeholder="Ex. : comptage du 30/11, casse constatée" @else placeholder="Facultatif" @endif></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">{{ $boutons[$type] }}</button></div>
  </form>
</x-panneau>
