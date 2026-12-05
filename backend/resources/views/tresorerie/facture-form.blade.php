{{-- Création d'une facture (éventuellement pour un jalon). FactureController. --}}
@extends('layouts.app')
@section('titre', 'Nouvelle facture')
@section('contenu')
<div class="entete"><div><h1>Nouvelle facture</h1><p>@if ($pre['jalon_id'])Préremplie depuis un jalon de projet.@elseif ($pre['devis_id'])Préremplie depuis un devis accepté.@elseif ($pre['intervention_id'])Préremplie depuis une intervention : indiquez le prix.@elseif ($pre['contrat_id'])Préremplie depuis un contrat de maintenance.@else Facture libre.@endif Le numéro est attribué automatiquement.</p></div></div>
<form method="post" action="/factures" class="carte">@csrf
  <input type="hidden" name="projet_id" value="{{ $pre['projet_id'] }}"><input type="hidden" name="devis_id" value="{{ $pre['devis_id'] }}"><input type="hidden" name="jalon_id" value="{{ $pre['jalon_id'] }}">
  <input type="hidden" name="intervention_id" value="{{ $pre['intervention_id'] }}"><input type="hidden" name="contrat_id" value="{{ old('contrat_id', $pre['contrat_id']) }}">
  <div class="champs">
    <label>Client<select name="tiers_id" required><option value="">—</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected(old('tiers_id', $pre['tiers_id']) == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
    <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $pre['devise']) === $d)>{{ $d }}</option>@endforeach</select></label>
    <label>Taxe (%)<input name="taxe_pct" value="{{ old('taxe_pct', $pre['taxe_pct']) }}" inputmode="decimal" placeholder="16"></label>
    <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" required></label>
    @if ($pre['contrat_id'] || old('contrat_id'))
    <label>Période facturée : du<input type="date" name="periode_debut" value="{{ old('periode_debut', $pre['periode_debut']) }}" required></label>
    <label>au<input type="date" name="periode_fin" value="{{ old('periode_fin', $pre['periode_fin']) }}" required></label>
    @endif
    <label>Échéance<input type="date" name="echeance" value="{{ old('echeance', today()->addDays((int) \App\Support\Erp::param('delai_paiement_jours'))->toDateString()) }}" required></label>
  </div>
  <h3>Lignes</h3>
  <div class="defile"><table>
    <tr><th>Désignation</th><th>Quantité</th><th>Prix unitaire</th></tr>
    @for ($i = 0; $i < max(6, count($pre['lignes']) + 2); $i++)
    @php $l = $pre['lignes'][$i] ?? null; @endphp
    <tr><td><input name="lignes[{{ $i }}][designation]" value="{{ old("lignes.$i.designation", $l['designation'] ?? '') }}"></td>
      <td style="width:110px"><input name="lignes[{{ $i }}][quantite]" value="{{ old("lignes.$i.quantite", $l['quantite'] ?? 1) }}" inputmode="decimal"></td>
      <td style="width:160px"><input name="lignes[{{ $i }}][prix]" value="{{ old("lignes.$i.prix", $l['prix'] ?? '') }}" inputmode="decimal"></td></tr>
    @endfor
  </table></div>
  <p><button class="btn">Créer la facture</button> <a class="btn clair" href="/factures">Annuler</a></p>
</form>
@endsection
