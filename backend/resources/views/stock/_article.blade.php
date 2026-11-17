{{-- Panneau de création ou de modification d'un article ($a) ; stock initial seulement avec le droit couts_stock. --}}
@php
  // Création ou modification d'un article. $a : article existant (modification) ou null (création).
  $a = $a ?? null;
  $ancien = old('_panneau') === $id;
  $val = fn ($cle, $defaut = null) => $ancien ? old($cle, $defaut) : $defaut;
@endphp
<x-panneau :id="$id" :titre="$a ? 'Modifier l\'article' : 'Nouvel article'">
  <form method="post" action="{{ $a ? '/stock/'.$a->id : '/stock' }}">@csrf<input type="hidden" name="_panneau" value="{{ $id }}">
    <div class="champs-panneau">
      <label>Désignation<input name="nom" value="{{ $val('nom', $a?->nom) }}" required placeholder="Caméra dôme IP 4 MP"></label>
      <div class="champs">
        <label>Référence<input name="reference" value="{{ $val('reference', $a?->reference) }}" placeholder="Automatique si vide"></label>
        <label>Catégorie<select name="categorie">@foreach (\App\Models\Article::CATEGORIES as $c)<option @selected($val('categorie', $a?->categorie) === $c)>{{ $c }}</option>@endforeach</select></label>
        <label>Unité<select name="unite">@foreach (\App\Models\Article::UNITES as $un)<option @selected($val('unite', $a?->unite ?? 'pièce') === $un)>{{ $un }}</option>@endforeach</select></label>
        <label>Seuil d'alerte<input name="seuil" value="{{ $val('seuil', $a ? \App\Support\Stock::qte($a->seuil) : null) }}" inputmode="decimal" placeholder="0 = pas d'alerte"></label>
      </div>
      <label>Emplacement<input name="emplacement" value="{{ $val('emplacement', $a?->emplacement) }}" placeholder="Magasin Matadi, étagère B2"></label>
      @if (! $a && auth()->user()->peut('couts_stock'))
      <div class="champs">
        <label>Stock initial<input name="quantite_initiale" value="{{ $val('quantite_initiale') }}" inputmode="decimal" placeholder="Facultatif"></label>
        <label>Prix d'achat unitaire (USD)<input name="prix_initial" value="{{ $val('prix_initial') }}" inputmode="decimal" placeholder="0,00"></label>
      </div>
      @endif
      <label>Description<textarea name="description" rows="3" placeholder="Marque, modèle, caractéristiques">{{ $val('description', $a?->description) }}</textarea></label>
      @if ($a)<label style="display:flex;align-items:center;font-weight:400"><input type="hidden" name="actif" value="0"><input type="checkbox" name="actif" value="1" @checked($val('actif', $a->actif))>Article actif (décochez pour le retirer des listes sans perdre son historique)</label>@endif
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">{{ $a ? 'Mettre à jour' : "Créer l'article" }}</button></div>
  </form>
</x-panneau>
