{{-- Fil de la conversation (rafraîchi en direct) : séparateurs de jour, bulles groupées, cartes d'annonce.
     Variables : $conversation, $messages, $moi, $direction, $lecteurs, $nouveauxDes. --}}
@php
  $annonces = $conversation->estAnnonces();
  $groupe = in_array($conversation->type, ['groupe', 'client'], true);
  $prec = null;
@endphp
@forelse ($messages as $m)
  @php
    $jour = $m->created_at->toDateString();
    $nouveauJour = ! $prec || $prec->created_at->toDateString() !== $jour;
    $suite = ! $annonces && ! $nouveauJour && $prec && $prec->user_id === $m->user_id && $prec->compte_client_id === $m->compte_client_id && $m->created_at->diffInMinutes($prec->created_at, true) < 5 && $nouveauxDes !== $m->id;
    $mien = $m->user_id === $moi->id;
    $prec = $m;
  @endphp
  @if ($nouveauJour)<div class="separateur-jour"><span>{{ \App\Support\Messagerie::jourLisible($m->created_at) }}</span></div>@endif
  @if ($nouveauxDes === $m->id)<div class="separateur-nouveaux" id="nouveaux"><span>Nouveaux messages</span></div>@endif

  @if ($annonces)
    @php $lecture = ($mien || $direction) && ! $m->estSupprime() ? \App\Support\Messagerie::lecture($m, $lecteurs) : null; @endphp
    <article class="annonce" id="m-{{ $m->id }}">
      <header class="annonce-tete">
        @include('messagerie._avatar', ['nom' => $m->auteurNom(), 'taille' => 42])
        <div class="annonce-qui">
          <b>{{ $mien ? 'Vous' : $m->auteurNom() }}</b>
          @if ($m->user && in_array($m->user->role, ['direction', 'admin'], true))<span class="badge marque">{{ \App\Models\User::ROLES[$m->user->role] }}</span>@endif
          <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('H:i') }}</time>
        </div>
        @include('messagerie._actions', ['m' => $m])
      </header>
      <div class="annonce-corps">@include('messagerie._contenu', ['m' => $m])</div>
      @include('messagerie._reactions', ['m' => $m])
      @unless ($m->estSupprime())
        <footer class="annonce-pied">
          @if ($lecture)
            <span class="annonce-lu" title="{{ $lecture['noms'] ? 'Lu par : '.implode(', ', $lecture['noms']) : 'Personne ne l\'a encore lu' }}"><x-icone nom="oeil" taille="15" /> Lu par {{ $lecture['lus'] }} sur {{ $lecture['total'] }}</span>
          @endif
          <span class="annonce-nb-rep"><x-icone nom="message" taille="15" /> {{ $m->reponses->count() ? pluriel($m->reponses->count(), 'réponse(s)') : 'Aucune réponse' }}</span>
        </footer>
      @endunless
      @if ($m->reponses->isNotEmpty())
        <div class="reponses">
          @foreach ($m->reponses as $rep)
            <div class="reponse" id="m-{{ $rep->id }}">
              @include('messagerie._avatar', ['nom' => $rep->auteurNom(), 'taille' => 30])
              <div class="reponse-bloc">
                <div class="reponse-bulle">
                  <div class="reponse-tete"><b>{{ $rep->user_id === $moi->id ? 'Vous' : $rep->auteurNom() }}</b> <time datetime="{{ $rep->created_at->toIso8601String() }}">{{ $rep->created_at->isSameDay($m->created_at) ? $rep->created_at->format('H:i') : \App\Support\Messagerie::jourLisible($rep->created_at).' · '.$rep->created_at->format('H:i') }}</time></div>
                  @include('messagerie._contenu', ['m' => $rep])
                </div>
                @include('messagerie._reactions', ['m' => $rep])
              </div>
              @include('messagerie._actions', ['m' => $rep])
            </div>
          @endforeach
        </div>
      @endif
      @unless ($m->estSupprime())
        <details class="repondre" data-repondre @if (old('_panneau') === 'saisie' && (string) old('parent_id') === (string) $m->id) open @endif>
          <summary><x-icone nom="message" taille="15" /> Répondre</summary>
          @include('messagerie._saisie', ['parent' => $m->id, 'invite' => 'Votre réponse, visible de toute l\'équipe…', 'complet' => false])
        </details>
      @endunless
    </article>
  @else
    @php
      $lecture = $mien && ! $m->estSupprime() ? \App\Support\Messagerie::lecture($m, $lecteurs) : null;
      $etat = ! $lecture ? null : ($lecture['total'] > 0 && $lecture['lus'] >= $lecture['total'] ? 'vu-tous' : ($lecture['lus'] > 0 ? 'vu-part' : 'envoye'));
      $media = ! $m->estSupprime() && ! $m->texte && ! $m->lien && $m->estImage();
    @endphp
    <article class="msg {{ $mien ? 'mien' : '' }} {{ $suite ? 'suite' : '' }}" id="m-{{ $m->id }}">
      @if ($groupe && ! $mien)
        @if ($suite)<span class="av-vide" aria-hidden="true"></span>@else @include('messagerie._avatar', ['nom' => $m->auteurNom(), 'taille' => 32]) @endif
      @endif
      <div class="msg-bloc">
        @if ($groupe && ! $mien && ! $suite)<span class="msg-auteur t-{{ \App\Support\Messagerie::teinte($m->auteurNom()) }}">{{ $m->auteurNom() }}</span>@endif
        <div class="bulle {{ $media ? 'media' : '' }} {{ $m->genre === 'sondage' ? 'large' : '' }}">
          @include('messagerie._contenu', ['m' => $m])
          <span class="msg-meta">
            <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('H:i') }}</time>
            @if ($etat)
              <span class="coches {{ $etat }}" title="{{ $etat === 'envoye' ? 'Envoyé' : ($groupe ? 'Vu par '.implode(', ', $lecture['noms']) : 'Vu') }}" aria-label="{{ $etat === 'envoye' ? 'Envoyé' : 'Vu' }}"><x-icone nom="vu" taille="16" trait="2" /></span>
            @endif
          </span>
        </div>
        @include('messagerie._reactions', ['m' => $m])
      </div>
      @include('messagerie._actions', ['m' => $m])
    </article>
  @endif
@empty
  <div class="fil-vide">
    <span class="fil-vide-icone"><x-icone :nom="$annonces ? 'cloche' : 'message'" taille="28" /></span>
    <b>{{ $annonces ? 'Aucune annonce pour l\'instant' : 'Aucun message' }}</b>
    <p>{{ $annonces ? ($direction ? 'Publiez une consigne, une orientation ou un sondage pour toute l\'équipe.' : 'Les annonces de la direction s\'afficheront ici.') : 'Dites bonjour : écrivez, envoyez une photo, un vocal ou lancez un sondage.' }}</p>
  </div>
@endforelse
