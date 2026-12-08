{{-- Champs d'une action de prospection (ajout et modification). Variables : $prospects, $min. --}}
<div class="champs">
  <label>Date<input type="date" name="date" value="{{ old('date') }}" min="{{ $min }}" required></label>
  <label>Heure<input type="time" name="heure" value="{{ old('heure') }}"></label>
</div>
<label>Type d'action<select name="type" required>@foreach (\App\Models\ActionProspection::TYPES as $ty)<option @selected(old('type') === $ty)>{{ $ty }}</option>@endforeach</select></label>
<label>Prospect ou client enregistré<select name="tiers_id"><option value="">— Aucun, cible libre ci-dessous —</option>@foreach ($prospects as $p)<option value="{{ $p->id }}" @selected((string) old('tiers_id') === (string) $p->id)>{{ $p->nom }}{{ $p->type === 'client' ? ' (client)' : '' }}</option>@endforeach</select></label>
<label>Ou cible libre<input name="cible" value="{{ old('cible') }}" maxlength="190" placeholder="Ex. : hôtels du boulevard du 30 juin, Société X (pas encore enregistrée)"></label>
<label>Objectif<input name="objectif" value="{{ old('objectif') }}" maxlength="500" placeholder="Ex. : présenter l'offre vidéosurveillance, obtenir un rendez-vous technique"></label>
