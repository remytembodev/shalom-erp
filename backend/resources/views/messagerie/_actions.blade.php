{{-- Barre d'actions au survol d'un message : réactions rapides, suppression. Variables : $m, $moi. --}}
@unless ($m->estSupprime())
  <div class="msg-actions" role="group" aria-label="Actions sur le message">
    @foreach (\App\Support\Messagerie::REACTIONS as $e)
      <form method="post" action="/messagerie/messages/{{ $m->id }}/reagir" data-ajax>@csrf<input type="hidden" name="emoji" value="{{ $e }}"><button type="submit" aria-label="Réagir {{ $e }}">{{ $e }}</button></form>
    @endforeach
    @if ($m->user_id === $moi->id || $moi->estAdmin())
      <form method="post" action="/messagerie/messages/{{ $m->id }}/supprimer" data-confirmer="Supprimer ce message ? Il sera effacé pour tout le monde." data-confirmer-titre="Supprimer le message" data-confirmer-bouton="Supprimer" data-danger>@csrf<button type="submit" class="msg-suppr" aria-label="Supprimer le message"><x-icone nom="poubelle" taille="16" /></button></form>
    @endif
  </div>
@endunless
