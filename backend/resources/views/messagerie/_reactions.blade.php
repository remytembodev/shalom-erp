{{-- Réactions posées (pastilles cliquables pour ajouter / retirer la sienne). Variables : $m, $moi. --}}
@php $groupes = $m->estSupprime() ? [] : \App\Support\Messagerie::reactions($m, $moi); @endphp
@if ($groupes)
  <div class="reactions">
    @foreach ($groupes as $g)
      <form method="post" action="/messagerie/messages/{{ $m->id }}/reagir" data-ajax>
        @csrf <input type="hidden" name="emoji" value="{{ $g['emoji'] }}">
        <button type="submit" class="reaction {{ $g['mien'] ? 'mien' : '' }}" title="{{ implode(', ', $g['noms']) }}" aria-label="{{ $g['emoji'] }} {{ $g['nombre'] }} : {{ implode(', ', $g['noms']) }}{{ $g['mien'] ? ' (retirer la vôtre)' : '' }}">{{ $g['emoji'] }} <b>{{ $g['nombre'] }}</b></button>
      </form>
    @endforeach
  </div>
@endif
