{{-- Création d'une facture (éventuellement pour un jalon). FactureController. --}}
@extends('layouts.app')
@section('titre', 'Nouvelle facture')
@section('contenu')
<div class="entete"><div><h1>Nouvelle facture</h1><p>@if ($pre['jalon_id'])Préremplie depuis un jalon de projet.@elseif ($pre['devis_id'])Préremplie depuis un devis accepté.@elseif ($pre['intervention_id'])Préremplie depuis une intervention : indiquez le prix.@elseif ($pre['contrat_id'])Préremplie depuis un contrat de maintenance.@else Facture libre.@endif Le numéro est attribué automatiquement.</p></div></div>
<form method="post" action="/factures" class="carte">@csrf
  <input type="hidden" name="projet_id" value="{{ $pre['projet_id'] }}"><input type="hidden" name="devis_id" value="{{ $pre['devis_id'] }}"><input type="hidden" name="jalon_id" value="{{ $pre['jalon_id'] }}">
  <input type="hidden" name="intervention_id" value="{{ $pre['intervention_id'] }}"><input type="hidden" name="contrat_id" value="{{ old('contrat_id', $pre['contrat_id']) }}">
  <div class="champs">
    <label>Client<select name="tiers_id" required data-delai-client><option value="">—</option>@foreach ($clients as $c)<option value="{{ $c->id }}" data-delai="{{ $c->delaiPaiement() }}" @selected(old('tiers_id', $pre['tiers_id']) == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
    <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $pre['devise']) === $d)>{{ $d }}</option>@endforeach</select></label>
    <label>Taxe (%)<input name="taxe_pct" value="{{ old('taxe_pct', $pre['taxe_pct']) }}" inputmode="decimal" placeholder="16"></label>
    <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" required></label>
    @if ($pre['contrat_id'] || old('contrat_id'))
    <label>Période facturée : du<input type="date" name="periode_debut" value="{{ old('periode_debut', $pre['periode_debut']) }}" required></label>
    <label>au<input type="date" name="periode_fin" value="{{ old('periode_fin', $pre['periode_fin']) }}" required></label>
    @endif
    @php $delai = $clients->firstWhere('id', old('tiers_id', $pre['tiers_id']))?->delaiPaiement() ?? (int) \App\Support\Erp::param('delai_paiement_jours'); @endphp
    <label>Échéance<input type="date" name="echeance" value="{{ old('echeance', today()->addDays($delai)->toDateString()) }}" required data-echeance>
      <small class="note" data-delai-note>Délai de paiement du client : {{ $delai }} jours</small></label>
  </div>
  <h3>Lignes</h3>
  <p class="note" style="margin-top:0">Autant de lignes que nécessaire : une nouvelle ligne apparaît dès que vous remplissez la dernière. Les lignes sans désignation sont ignorées.</p>
  {{-- Lignes reprises après une erreur de saisie, sinon celles du document d'origine ; toujours une ligne vide à la fin --}}
  @php $lignes = array_values(old('lignes') ? array_filter(old('lignes'), fn ($l) => trim($l['designation'] ?? '') !== '') : $pre['lignes']); $lignes[] = ['designation' => '', 'quantite' => 1, 'prix' => '']; @endphp
  <div class="defile"><table class="lignes" id="lignes-facture" data-lignes>
    <thead><tr><th>Désignation</th><th style="width:110px">Quantité</th><th style="width:160px">Prix unitaire</th><th class="n">Montant</th><th><span class="visuellement-cache">Retirer</span></th></tr></thead>
    <tbody>
    @foreach ($lignes as $i => $l)
    <tr><td><input name="lignes[{{ $i }}][designation]" value="{{ $l['designation'] ?? '' }}" aria-label="Désignation"></td>
      <td><input name="lignes[{{ $i }}][quantite]" value="{{ $l['quantite'] ?? 1 }}" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[{{ $i }}][prix]" value="{{ $l['prix'] ?? '' }}" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td></tr>
    @endforeach
    </tbody>
  </table></div>
  <template data-modele>
    <tr><td><input name="lignes[__i__][designation]" aria-label="Désignation"></td>
      <td><input name="lignes[__i__][quantite]" value="1" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[__i__][prix]" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td></tr>
  </template>
  <div class="pied-lignes">
    <button type="button" class="btn clair petit" data-ajouter-ligne="lignes-facture"><x-icone nom="plus" taille="16" trait="2.25" />Ajouter une ligne</button>
    <dl class="totaux-lignes" aria-live="polite">
      <dt>Total hors taxe</dt><dd data-total="ht">0,00</dd>
      <dt>Taxe</dt><dd data-total="taxe">0,00</dd>
      <dt class="fort">Total</dt><dd class="fort" data-total="ttc">0,00</dd>
    </dl>
  </div>
  <p><button class="btn">Créer la facture</button> <a class="btn clair" href="/factures">Annuler</a></p>
</form>
@endsection
