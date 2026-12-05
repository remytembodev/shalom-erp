{{-- Nouveau bon de commande ou brouillon à modifier : lignes en nombre illimité, liées ou non à un article du stock. AchatController::nouvelle / modifier. --}}
@extends('layouts.app')
@section('titre', $bc ? 'Modifier '.$bc->numero : 'Nouveau bon de commande')
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $bc ? $bc->numero : 'Nouveau bon de commande' }}</span>@endsection
@section('contenu')
@php
  $lignes = old('lignes') !== null
    ? array_values(array_filter(old('lignes'), fn ($l) => trim($l['designation'] ?? '') !== '' || ! empty($l['article_id'])))
    : ($bc ? $bc->lignes->map(fn ($l) => ['article_id' => $l->article_id, 'designation' => $l->designation, 'quantite' => $l->quantite + 0, 'prix' => $l->prix + 0])->all() : []);
  $lignes[] = ['article_id' => '', 'designation' => '', 'quantite' => 1, 'prix' => ''];
  $options = fn ($choisi) => $articles->map(fn ($a) => '<option value="'.$a->id.'" data-designation="'.e($a->nom).'" data-prix="'.e(round($a->cmp, 2) ?: '').'"'.($choisi == $a->id ? ' selected' : '').'>'.e($a->nom).($a->reference ? ' ('.e($a->reference).')' : '').'</option>')->implode('');
@endphp
<div class="entete"><div><h1>{{ $bc ? 'Modifier le bon '.$bc->numero : 'Nouveau bon de commande' }}</h1><p>Autant de lignes que nécessaire. Une ligne liée à un article du stock y entrera automatiquement à la réception.</p></div></div>
<form method="post" action="{{ $bc ? '/achats/commandes/'.$bc->id : '/achats/commandes' }}" class="carte">@csrf
  <div class="champs">
    <label>Fournisseur<x-choix-distant name="tiers_id" liste="fournisseurs" :valeur="old('tiers_id', $fournisseur?->id)" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : $fournisseur?->nom" placeholder="Tapez le nom du fournisseur" required /></label>
    <label>Date<input type="date" name="date" value="{{ old('date', $bc?->date?->toDateString() ?? today()->toDateString()) }}" required></label>
    <label>Livraison prévue<input type="date" name="livraison_prevue" value="{{ old('livraison_prevue', $bc?->livraison_prevue?->toDateString()) }}"></label>
    <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $bc?->devise ?? 'USD') === $d)>{{ $d }}</option>@endforeach</select></label>
    <label>Projet (facultatif)<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected(old('projet_id', $bc?->projet_id) == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
  </div>
  <p class="note">Pas encore de fiche pour ce fournisseur ? <a href="/achats/fournisseurs#nouveau" target="_blank" rel="noopener">Créez-la dans un nouvel onglet</a> (votre saisie est conservée ici), puis tapez son nom ci-dessus.</p>

  <h3>Lignes</h3>
  <div class="defile"><table class="lignes" id="lignes-commande" data-lignes>
    <thead><tr><th style="width:220px">Article du stock</th><th>Désignation</th><th style="width:110px">Quantité</th><th style="width:150px">Prix unitaire</th><th class="n">Montant</th><th><span class="visuellement-cache">Retirer</span></th></tr></thead>
    <tbody>
    @foreach ($lignes as $i => $l)
    <tr>
      <td><select name="lignes[{{ $i }}][article_id]" aria-label="Article du stock"><option value="">— hors stock —</option>{!! $options($l['article_id'] ?? null) !!}</select></td>
      <td><input name="lignes[{{ $i }}][designation]" value="{{ $l['designation'] ?? '' }}" aria-label="Désignation"></td>
      <td><input name="lignes[{{ $i }}][quantite]" value="{{ $l['quantite'] ?? 1 }}" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[{{ $i }}][prix]" value="{{ $l['prix'] ?? '' }}" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td>
    </tr>
    @endforeach
    </tbody>
  </table></div>
  <template data-modele>
    <tr>
      <td><select name="lignes[__i__][article_id]" aria-label="Article du stock"><option value="">— hors stock —</option>{!! $options(null) !!}</select></td>
      <td><input name="lignes[__i__][designation]" aria-label="Désignation"></td>
      <td><input name="lignes[__i__][quantite]" value="1" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[__i__][prix]" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td>
    </tr>
  </template>
  <div class="pied-lignes">
    <button type="button" class="btn clair petit" data-ajouter-ligne="lignes-commande"><x-icone nom="plus" taille="16" trait="2.25" />Ajouter une ligne</button>
    <dl class="totaux-lignes" aria-live="polite"><dt>Lignes</dt><dd data-total="nombre">0 ligne</dd><dt class="fort">Total</dt><dd class="fort" data-total="ttc">0,00</dd></dl>
  </div>
  <label>Notes pour le fournisseur<textarea name="notes" rows="2" placeholder="Conditions de livraison, contact sur place…">{{ old('notes', $bc?->notes) }}</textarea></label>
  <p style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn" name="commander" value="1">Enregistrer et passer la commande</button>
    <button class="btn clair">Enregistrer en brouillon</button>
    <a class="btn clair" href="{{ $bc ? '/achats/commandes/'.$bc->id : '/achats' }}">Annuler</a>
  </p>
</form>
@endsection
