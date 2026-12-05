{{-- Champs d'une fiche fournisseur (création et modification). --}}
<label>Nom<input name="nom" value="{{ old('nom', $t?->nom) }}" required></label>
<div class="champs">
  <label>Personne à contacter<input name="contact" value="{{ old('contact', $t?->contact) }}"></label>
  <label>Téléphone<input name="telephone" value="{{ old('telephone', $t?->telephone) }}" inputmode="tel"></label>
  <label>E-mail<input type="email" name="email" value="{{ old('email', $t?->email) }}"></label>
  <label>Secteur<input name="secteur" value="{{ old('secteur', $t?->secteur) }}" placeholder="Ex. : matériel de sécurité, transport"></label>
</div>
<label>Adresse<input name="adresse" value="{{ old('adresse', $t?->adresse) }}"></label>
