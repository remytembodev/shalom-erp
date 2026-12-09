{{-- Cases à cocher des membres d'un groupe. Variables : $collegues, $choisis (ids). --}}
<fieldset class="liste-choix">
  <legend>Membres <small class="note">(vous en faites partie d'office)</small></legend>
  @foreach ($collegues->groupBy('role') as $role => $personnes)
    <p class="note" style="margin:8px 0 2px">{{ \App\Models\User::ROLES[$role] ?? $role }}</p>
    @foreach ($personnes as $p)
      <label class="choix-personne"><input type="checkbox" name="membres[]" value="{{ $p->id }}" @checked(in_array($p->id, array_map('intval', (array) $choisis), true))> @include('messagerie._avatar', ['nom' => $p->name, 'taille' => 32]) <span><b>{{ $p->name }}</b></span></label>
    @endforeach
  @endforeach
</fieldset>
