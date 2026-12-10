{{-- Champs d'une réunion. Variables : $invitables, $reunion (modification, facultatif), $immediate (sans date ni heure), $prefixe (id unique des champs). --}}
@php
  $reunion ??= null; $immediate ??= false;
  $retour = old('_panneau') === $panneau;
  $val = fn ($champ, $defaut = null) => $retour ? old($champ, $defaut) : ($reunion ? $reunion->$champ : $defaut);
  $choisis = array_map('intval', (array) ($retour ? old('invites', []) : ($reunion ? $reunion->invites->pluck('id')->all() : [])));
  $prochaineHeure = now()->addHour()->startOfHour();
@endphp
<label>Objet de la réunion<input name="titre" value="{{ $val('titre') }}" maxlength="150" required placeholder="Ex. : Revue du planning de la semaine"></label>
@unless ($immediate)
  <div class="champs">
    <label>Date<input type="date" name="date" value="{{ $retour ? old('date') : ($reunion ? $reunion->debut->toDateString() : $prochaineHeure->toDateString()) }}" min="{{ today()->toDateString() }}" required></label>
    <label>Heure de début<input type="time" name="heure" value="{{ $retour ? old('heure') : ($reunion ? $reunion->debut->format('H:i') : $prochaineHeure->format('H:i')) }}" required></label>
    <label>Durée prévue<select name="duree">
      @foreach (\App\Support\Reunions::DUREES as $d)
        <option value="{{ $d }}" @selected((int) $val('duree', 60) === $d)>{{ $d < 60 ? $d.' min' : intdiv($d, 60).' h'.($d % 60 ? ' '.($d % 60) : '') }}</option>
      @endforeach
    </select></label>
  </div>
@else
  <label>Durée prévue<select name="duree">
    @foreach ([15, 30, 45, 60, 90, 120] as $d)<option value="{{ $d }}" @selected((int) old('duree', 30) === $d)>{{ $d < 60 ? $d.' min' : intdiv($d, 60).' h'.($d % 60 ? ' '.($d % 60) : '') }}</option>@endforeach
  </select></label>
@endunless
<label>Ordre du jour <small class="note">(facultatif)</small><textarea name="description" rows="{{ $immediate ? 2 : 4 }}" maxlength="2000" placeholder="Points à aborder, documents à préparer…">{{ $val('description') }}</textarea></label>
<fieldset class="liste-choix" data-zone-invites>
  <legend>Participants <small class="note">(vous en faites partie d'office)</small></legend>
  <input type="search" class="filtre-invites" placeholder="Rechercher un collègue…" aria-label="Rechercher un collègue" data-filtre-invites>
  @foreach ($invitables->groupBy('role') as $role => $personnes)
    <p class="note" style="margin:8px 0 2px">{{ \App\Models\User::ROLES[$role] ?? $role }}</p>
    @foreach ($personnes as $p)
      <label class="choix-personne"><input type="checkbox" name="invites[]" value="{{ $p->id }}" @checked(in_array($p->id, $choisis, true))> @include('messagerie._avatar', ['nom' => $p->name, 'taille' => 32]) <span><b>{{ $p->name }}</b></span></label>
    @endforeach
  @endforeach
</fieldset>
