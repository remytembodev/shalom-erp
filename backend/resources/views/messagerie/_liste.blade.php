{{-- Liste des conversations (rafraîchie en direct). Variables : $conversations, $conversation (ouverte), $moi. --}}
@foreach ($conversations as $c)
  @php
    $actif = $c->id === $conversation->id;
    $nomC = $c->titrePour($moi);
    $d = $c->dernier;
  @endphp
  <a href="/messagerie/{{ $c->id }}" class="conv {{ $actif ? 'actif' : '' }} {{ $c->non_lus ? 'non-lu' : '' }}" data-nom="{{ mb_strtolower($nomC) }}" @if ($actif) aria-current="page" @endif>
    @if ($c->estAnnonces())
      @include('messagerie._avatar', ['nom' => 'Annonces', 'icone' => 'cloche', 'classe' => 'av-annonces', 'taille' => 44])
    @elseif ($c->type === 'groupe')
      @include('messagerie._avatar', ['nom' => $nomC, 'icone' => 'personnes', 'classe' => 'av-groupe', 'taille' => 44])
    @elseif ($c->estClient())
      @include('messagerie._avatar', ['nom' => $nomC, 'icone' => 'mallette', 'classe' => 'av-client', 'taille' => 44])
    @else
      @include('messagerie._avatar', ['nom' => $nomC, 'taille' => 44])
    @endif
    <span class="conv-texte">
      <span class="conv-ligne">
        <span class="conv-nom">{{ $nomC }}</span>
        @if ($d)<time class="conv-heure">{{ $d->created_at->isToday() ? $d->created_at->format('H:i') : ($d->created_at->isYesterday() ? 'Hier' : $d->created_at->format('d/m')) }}</time>@endif
      </span>
      <span class="conv-ligne">
        <span class="conv-apercu">
          @if ($d)
            @if ($d->user_id === $moi->id)<span class="conv-vous">Vous :</span>@elseif ($c->type !== 'prive'){{ \Illuminate\Support\Str::before($d->auteurNom(), ' ') }} :@endif
            @if ($d->genre === 'vocal' && ! $d->estSupprime())<x-icone nom="micro" taille="13" />@elseif ($d->genre === 'sondage' && ! $d->estSupprime())<x-icone nom="sondage" taille="13" />@elseif ($d->estImage())<x-icone nom="image" taille="13" />@endif
            {{ $d->apercu() }}
          @else
            {{ $c->estAnnonces() ? 'Aucune annonce pour l\'instant' : 'Aucun message' }}
          @endif
        </span>
        @if ($c->non_lus)<span class="conv-pastille" aria-label="{{ pluriel($c->non_lus, 'message(s) non lu(s)') }}">{{ $c->non_lus > 99 ? '99+' : $c->non_lus }}</span>@endif
      </span>
    </span>
  </a>
@endforeach
