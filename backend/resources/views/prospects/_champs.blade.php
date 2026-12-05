{{-- Champs communs d'une fiche client, prospect ou fournisseur. --}}
<div class="champs">
  <label>Type<select name="type">@foreach (['prospect' => 'Prospect', 'client' => 'Client', 'fournisseur' => 'Fournisseur'] as $k => $v)<option value="{{ $k }}" @selected(old('type', $t->type) === $k)>{{ $v }}</option>@endforeach</select></label>
  <label>Nom (entreprise ou particulier)<input name="nom" value="{{ old('nom', $t->nom) }}" required placeholder="Ex. : Hôtel Bel Horizon"></label>
  <label>Personne de contact<input name="contact" value="{{ old('contact', $t->contact) }}" placeholder="Ex. : Mme Kabeya"></label>
  <label>Téléphone<input name="telephone" value="{{ old('telephone', $t->telephone) }}" inputmode="tel" placeholder="+243 81 000 0000"></label>
  <label>E-mail<input type="email" name="email" value="{{ old('email', $t->email) }}" placeholder="contact@exemple.cd"></label>
  <label>Adresse<input name="adresse" value="{{ old('adresse', $t->adresse) }}" placeholder="Avenue, numéro, quartier, ville"></label>
  <label>Secteur d'activité<input name="secteur" value="{{ old('secteur', $t->secteur) }}" placeholder="Ex. : Hôtellerie, Santé, Banque"></label>
  <label>Origine du contact<select name="origine"><option value="">—</option>@foreach (\App\Models\Tiers::ORIGINES as $o)<option @selected(old('origine', $t->origine) === $o)>{{ $o }}</option>@endforeach</select></label>
  <label>Acompte à la commande (%)<input type="number" name="acompte_pct" value="{{ old('acompte_pct', $t->acompte_pct !== null ? $t->acompte_pct + 0 : '') }}" min="0" max="100" step="any" placeholder="{{ \App\Support\Erp::param('acompte_pct') }} (par défaut)"></label>
  <label>Délai de paiement des factures (jours)<input type="number" name="delai_paiement_jours" value="{{ old('delai_paiement_jours', $t->delai_paiement_jours) }}" min="0" max="365" placeholder="{{ \App\Support\Erp::param('delai_paiement_jours') }} (par défaut)"></label>
  @if (auth()->user()->peut('valider'))
  <label>Commercial attribué<select name="commercial_id"><option value="">Non attribué</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(old('commercial_id', $t->commercial_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
  @endif
</div>
