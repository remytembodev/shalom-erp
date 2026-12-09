{{-- Un message : auteur, heure, texte, pièce jointe, fiche liée. Variables : $m (Message), $moi (User), $bulle (bool : style conversation). --}}
@php
  $mien = $m->user_id === $moi->id;
  $quand = $m->created_at->isToday() ? $m->created_at->format('H:i') : ($m->created_at->isYesterday() ? 'Hier '.$m->created_at->format('H:i') : jour($m->created_at).' '.$m->created_at->format('H:i'));
@endphp
<article class="msg {{ $bulle ? 'bulle' : '' }} {{ $mien ? 'mien' : '' }}" id="m-{{ $m->id }}">
  @unless ($bulle && $mien)<x-initiales :nom="$m->user?->name" taille="petit" />@endunless
  <div class="msg-corps">
    <div class="msg-tete">
      <strong>{{ $mien ? 'Vous' : ($m->user?->name ?? 'Ancien utilisateur') }}</strong>
      @if ($m->user && in_array($m->user->role, ['direction', 'admin'], true) && ! $mien)<span class="badge marque">{{ \App\Models\User::ROLES[$m->user->role] }}</span>@endif
      <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $quand }}</time>
    </div>
    @if ($m->estSupprime())
      <p class="msg-supprime">Message supprimé</p>
    @else
      @if ($m->texte)<p class="msg-texte">{!! nl2br(e($m->texte)) !!}</p>@endif
      @if ($m->lien)
        <a class="msg-fiche" href="{{ $m->lien }}"><x-icone nom="fleche" taille="16" /> <span>{{ $m->lien_titre }}</span></a>
      @endif
      @if ($m->fichier)
        @if ($m->estImage())
          <a href="/messagerie/messages/{{ $m->id }}/fichier?voir=1" target="_blank" rel="noopener" class="msg-image"><img src="/messagerie/messages/{{ $m->id }}/fichier?voir=1" alt="{{ $m->fichier_nom }}" loading="lazy"></a>
        @else
          <a class="msg-fichier" href="/messagerie/messages/{{ $m->id }}/fichier"><x-icone nom="telecharger" taille="16" /> <span>{{ $m->fichier_nom }}</span> <small>{{ number_format(($m->fichier_taille ?? 0) / 1024, 0, ',', ' ') }} Ko</small></a>
        @endif
      @endif
      @if ($mien || $moi->estAdmin())
        <form method="post" action="/messagerie/messages/{{ $m->id }}/supprimer" class="msg-suppr" data-confirmer="Supprimer ce message ? Il sera effacé pour tout le monde.">@csrf<button class="lien-discret" type="submit">Supprimer</button></form>
      @endif
    @endif
  </div>
</article>
