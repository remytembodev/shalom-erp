<div class="champs">
  <label>Type<select name="type">@foreach (['prospect' => 'Prospect', 'client' => 'Client', 'fournisseur' => 'Fournisseur'] as $k => $v)<option value="{{ $k }}" @selected(old('type', $t->type) === $k)>{{ $v }}</option>@endforeach</select></label>
  <label>Nom (entreprise ou particulier)<input name="nom" value="{{ old('nom', $t->nom) }}" required></label>
  <label>Personne de contact<input name="contact" value="{{ old('contact', $t->contact) }}"></label>
  <label>Téléphone<input name="telephone" value="{{ old('telephone', $t->telephone) }}" inputmode="tel"></label>
  <label>E-mail<input type="email" name="email" value="{{ old('email', $t->email) }}"></label>
  <label>Adresse<input name="adresse" value="{{ old('adresse', $t->adresse) }}"></label>
  <label>Secteur d'activité<input name="secteur" value="{{ old('secteur', $t->secteur) }}"></label>
  <label>Origine du contact<select name="origine"><option value="">—</option>@foreach (\App\Models\Tiers::ORIGINES as $o)<option @selected(old('origine', $t->origine) === $o)>{{ $o }}</option>@endforeach</select></label>
  @if (auth()->user()->peut('valider'))
  <label>Commercial attribué<select name="commercial_id"><option value="">Non attribué</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(old('commercial_id', $t->commercial_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
  @endif
</div>
