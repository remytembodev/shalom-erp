{{-- Sondage : choix (radio ou cases), barres de résultats, votants, clôture. Variables : $s (Sondage), $res (Messagerie::resultats). --}}
@php $voirResultats = $res['a_vote'] || $res['clos'] || $res['peut_clore']; $max = collect($res['options'])->max('voix'); @endphp
<div class="sondage {{ $res['clos'] ? 'clos' : '' }}">
  <div class="sondage-tete"><x-icone nom="sondage" taille="16" /> <span>Sondage{{ $res['multiple'] ? ' · plusieurs choix possibles' : '' }}</span></div>
  <p class="sondage-question">{{ $res['question'] }}</p>
  <form method="post" action="/messagerie/sondages/{{ $s->id }}/voter" data-ajax data-sondage>
    @csrf
    <ul class="sondage-options">
      @foreach ($res['options'] as $o)
        <li>
          <label class="sondage-option {{ $o['mien'] ? 'mien' : '' }} {{ $res['clos'] && $max > 0 && $o['voix'] === $max ? 'gagnant' : '' }}" @if ($o['noms']) title="{{ implode(', ', $o['noms']) }}" @endif>
            @unless ($res['clos'])<input type="{{ $res['multiple'] ? 'checkbox' : 'radio' }}" name="options[]" value="{{ $o['id'] }}" @checked($o['mien'])>@endunless
            <span class="sondage-barre" style="width: {{ $voirResultats ? $o['pourcentage'] : 0 }}%" aria-hidden="true"></span>
            <span class="sondage-libelle">{{ $o['libelle'] }}</span>
            @if ($voirResultats)<span class="sondage-voix">{{ $o['pourcentage'] }} % <small>({{ $o['voix'] }})</small></span>@endif
          </label>
        </li>
      @endforeach
    </ul>
    <div class="sondage-pied">
      <span class="note">{{ pluriel($res['votants'], 'votant(s)') }}@if ($res['clos']) · <b>Sondage clos</b>@elseif (! $res['a_vote'] && ! $res['peut_clore']) · votez pour voir les résultats @endif</span>
      @unless ($res['clos'])<button class="btn petit" type="submit">{{ $res['a_vote'] ? 'Changer mon vote' : 'Voter' }}</button>@endunless
    </div>
  </form>
  @if ($res['peut_clore'])
    <form method="post" action="/messagerie/sondages/{{ $s->id }}/clore" data-ajax class="sondage-clore">
      @csrf @if ($res['clos'])<input type="hidden" name="rouvrir" value="1">@endif
      <button type="submit" class="lien-discret">{{ $res['clos'] ? 'Rouvrir le sondage' : 'Clore le sondage' }}</button>
    </form>
  @endif
</div>
