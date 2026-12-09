{{-- Messagerie interne : liste des conversations à gauche, fil ouvert à droite. MessagerieController::afficher. --}}
@extends('layouts.app')
@section('titre', 'Messagerie')
@php
  $moi = auth()->user();
  $annonces = $conversation->estAnnonces();
  $titre = $conversation->titrePour($moi);
  $autre = $conversation->interlocuteur($moi);
  $nouveauxDes = $dernierLu > 0 ? $messages->first(fn ($m) => $m->id > $dernierLu && $m->user_id !== $moi->id)?->id : null;
@endphp
@section('contenu')
<div class="entete">
  <div>
    <h1>Messagerie</h1>
    <p>Les annonces de la direction pour toute l'équipe, vos conversations privées et vos groupes.</p>
  </div>
  <div class="actions">
    <button type="button" class="btn" data-ouvrir="nouveau-prive"><x-icone nom="plus" taille="16" /> Nouveau message</button>
    @if ($direction)<button type="button" class="btn clair" data-ouvrir="nouveau-groupe"><x-icone nom="personnes" taille="16" /> Nouveau groupe</button>@endif
  </div>
</div>

<div class="messagerie">
  <nav class="carte liste-conversations" aria-label="Conversations">
    @foreach ($conversations as $c)
      @php $actif = $c->id === $conversation->id; @endphp
      <a href="/messagerie/{{ $c->id }}" class="conv {{ $actif ? 'actif' : '' }} {{ $c->non_lus ? 'non-lu' : '' }}" @if ($actif) aria-current="page" @endif>
        @if ($c->estAnnonces())
          <span class="initiales petit conv-annonces" aria-hidden="true"><x-icone nom="cloche" taille="16" /></span>
        @elseif ($c->type === 'groupe')
          <span class="initiales petit conv-groupe" aria-hidden="true"><x-icone nom="personnes" taille="16" /></span>
        @else
          <x-initiales :nom="$c->titrePour($moi)" taille="petit" />
        @endif
        <span class="conv-texte">
          <span class="conv-nom">{{ $c->titrePour($moi) }}</span>
          <span class="conv-apercu">
            @if ($c->dernier){{ $c->dernier->user_id === $moi->id ? 'Vous : ' : ($c->type !== 'prive' ? \Illuminate\Support\Str::before($c->dernier->user?->name ?? '', ' ').' : ' : '') }}{{ $c->dernier->apercu() }}
            @else{{ $c->estAnnonces() ? 'Aucune annonce pour l\'instant' : 'Aucun message' }}@endif
          </span>
        </span>
        <span class="conv-meta">
          @if ($c->dernier)<time>{{ $c->dernier->created_at->isToday() ? $c->dernier->created_at->format('H:i') : $c->dernier->created_at->format('d/m') }}</time>@endif
          @if ($c->non_lus)<span class="pastille" aria-label="{{ pluriel($c->non_lus, 'message(s) non lu(s)') }}">{{ $c->non_lus }}</span>@endif
        </span>
      </a>
    @endforeach
    @if ($conversations->count() === 1)
      <p class="note" style="padding:12px 16px;margin:0">Pour écrire à un collègue, touchez « Nouveau message ».</p>
    @endif
  </nav>

  <section class="carte fil-conv" aria-labelledby="fil-titre" data-etat="/messagerie/{{ $conversation->id }}/etat" data-dernier="{{ $dernierId }}">
    <header class="fil-conv-tete">
      <div>
        <h2 id="fil-titre">{{ $titre }}</h2>
        <p class="note">
          @if ($annonces)
            {{ $direction ? 'Ce que vous publiez ici est envoyé à toute l\'équipe. Chacun peut répondre sous une annonce.' : 'Les messages de la direction à toute l\'équipe. Vous pouvez répondre sous une annonce.' }}
          @elseif ($conversation->type === 'groupe')
            {{ pluriel($conversation->membres->count(), 'membre(s)') }} : {{ $conversation->membres->pluck('name')->sort()->implode(', ') }}
          @else
            Conversation privée{{ $autre ? ' avec '.$autre->name.' ('.(\App\Models\User::ROLES[$autre->role] ?? $autre->role).')' : '' }} : vous seuls la voyez.
          @endif
        </p>
      </div>
      @if ($conversation->type === 'groupe' && $direction)
        <button type="button" class="btn clair petit" data-ouvrir="modifier-groupe"><x-icone nom="crayon" taille="16" /> Membres</button>
      @endif
    </header>

    <div class="fil-conv-messages" data-defiler-bas>
      <div class="nouveaux-messages" role="status" hidden><span>De nouveaux messages sont arrivés.</span> <a href="/messagerie/{{ $conversation->id }}">Actualiser</a></div>
      @forelse ($messages as $m)
        @if ($nouveauxDes === $m->id)<div class="separateur-nouveaux"><span>Nouveaux messages</span></div>@endif
        @if ($annonces)
          <div class="annonce">
            @include('messagerie._message', ['m' => $m, 'bulle' => false])
            @if ($m->reponses->isNotEmpty())
              <div class="reponses">
                @foreach ($m->reponses as $rep)
                  @include('messagerie._message', ['m' => $rep, 'bulle' => false])
                @endforeach
              </div>
            @endif
            @unless ($m->estSupprime())
              <details class="repondre" @if (old('_panneau') === 'saisie' && (string) old('parent_id') === (string) $m->id) open @endif>
                <summary>Répondre{{ $m->reponses->count() ? ' ('.pluriel($m->reponses->count(), 'réponse(s)').')' : '' }}</summary>
                @include('messagerie._saisie', ['parent' => $m->id, 'invite' => 'Votre réponse, visible de toute l\'équipe…', 'bouton' => 'Répondre'])
              </details>
            @endunless
          </div>
        @else
          @include('messagerie._message', ['m' => $m, 'bulle' => true])
        @endif
      @empty
        <x-vide icone="message" :titre="$annonces ? 'Aucune annonce pour l\'instant' : 'Aucun message'" :texte="$annonces ? ($direction ? 'Publiez une consigne, une orientation ou une information pour toute l\'équipe.' : 'Les annonces de la direction s\'afficheront ici.') : 'Écrivez le premier message ci-dessous.'" />
      @endforelse
    </div>

    @if (! $annonces || $direction)
      <div class="fil-conv-saisie">
        @include('messagerie._saisie', ['parent' => null, 'invite' => $annonces ? 'Annonce pour toute l\'équipe : consigne, orientation, information…' : 'Votre message…', 'bouton' => $annonces ? 'Publier l\'annonce' : 'Envoyer'])
      </div>
    @endif
  </section>
</div>

<x-panneau id="nouveau-prive" titre="Nouveau message privé">
  <form method="post" action="/messagerie/prive">
    @csrf <input type="hidden" name="_panneau" value="nouveau-prive">
    <p class="note" style="margin-top:0">Choisissez la personne : la conversation reste entre vous deux.</p>
    <div class="liste-choix" role="radiogroup" aria-label="Collègue">
      @foreach ($collegues as $p)
        <label class="choix-personne"><input type="radio" name="user_id" value="{{ $p->id }}" required> <x-initiales :nom="$p->name" taille="petit" /> <span><b>{{ $p->name }}</b><small>{{ \App\Models\User::ROLES[$p->role] ?? $p->role }}</small></span></label>
      @endforeach
    </div>
    <div class="actions"><button class="btn" type="submit">Ouvrir la conversation</button></div>
  </form>
</x-panneau>

@if ($direction)
  <x-panneau id="nouveau-groupe" titre="Nouveau groupe">
    <form method="post" action="/messagerie/groupes">
      @csrf <input type="hidden" name="_panneau" value="nouveau-groupe">
      <label>Nom du groupe<input name="nom" required maxlength="120" placeholder="ex. Commerciaux, Chefs de projet" value="{{ old('nom') }}"></label>
      @include('messagerie._membres', ['choisis' => old('membres', [])])
      <div class="actions"><button class="btn" type="submit">Créer le groupe</button></div>
    </form>
  </x-panneau>
  @if ($conversation->type === 'groupe')
    <x-panneau id="modifier-groupe" titre="Modifier le groupe">
      <form method="post" action="/messagerie/groupes/{{ $conversation->id }}">
        @csrf <input type="hidden" name="_panneau" value="modifier-groupe">
        <label>Nom du groupe<input name="nom" required maxlength="120" value="{{ old('nom', $conversation->nom) }}"></label>
        @include('messagerie._membres', ['choisis' => old('membres', $conversation->membres->pluck('id')->all())])
        <p class="note">Une personne retirée ne voit plus ce groupe.</p>
        <div class="actions"><button class="btn" type="submit">Enregistrer</button></div>
      </form>
    </x-panneau>
  @endif
@endif
@endsection
