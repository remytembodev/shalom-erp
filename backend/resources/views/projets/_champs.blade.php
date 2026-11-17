{{-- Champs communs du formulaire de projet (création et modification). --}}
<div class="champs">
  <label class="large">Nom du projet<input name="nom" value="{{ old('nom', $p->nom) }}" required placeholder="Ex. : Vidéosurveillance Hôtel Bel Horizon"></label>
  <label>Client<select name="tiers_id"><option value="">—</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected(old('tiers_id', $p->tiers_id) == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
  <label>Chef de projet<select name="chef_id"><option value="">—</option>@foreach ($utilisateurs as $x)<option value="{{ $x->id }}" @selected(old('chef_id', $p->chef_id) == $x->id)>{{ $x->name }}</option>@endforeach</select></label>
  <label>Début<input type="date" name="debut" value="{{ old('debut', $p->debut?->toDateString()) }}"></label>
  <label>Fin prévue<input type="date" name="fin" value="{{ old('fin', $p->fin?->toDateString()) }}"></label>
  <label>Montant du contrat<input name="montant" value="{{ old('montant', $p->montant) }}" inputmode="decimal" placeholder="0,00"></label>
  <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $p->devise) === $d)>{{ $d }}</option>@endforeach</select></label>
  <label>Statut<select name="statut">@foreach (\App\Models\Projet::STATUTS as $s)<option @selected(old('statut', $p->statut) === $s)>{{ $s }}</option>@endforeach</select></label>
  <label class="large">Description<textarea name="description" rows="2" placeholder="Périmètre, lieu, contraintes du chantier…">{{ old('description', $p->description) }}</textarea></label>
</div>
