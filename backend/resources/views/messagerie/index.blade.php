{{-- Messagerie interne : liste des conversations à gauche, fil ouvert à droite (mis à jour en direct). MessagerieController::afficher. --}}
@extends('layouts.app')
@section('titre', 'Messagerie')
@php
  $moi = auth()->user();
  $annonces = $conversation->estAnnonces();
  $titre = $conversation->titrePour($moi);
  $autre = $conversation->interlocuteur($moi);
  $nouveauxDes = $dernierLu > 0 ? $messages->first(fn ($m) => $m->id > $dernierLu && $m->user_id !== $moi->id)?->id : null;
  $totalNonLus = $conversations->sum('non_lus');
@endphp
@section('contenu')
<div class="messagerie {{ request()->is('messagerie/*') ? 'sur-fil' : '' }}" data-messagerie>
  <aside class="carte panneau-conv" aria-label="Conversations">
    <div class="panneau-conv-tete">
      <h1>Messagerie</h1>
      <div class="panneau-conv-actions">
        @if ($direction)<button type="button" class="saisie-btn" data-ouvrir="nouveau-groupe" aria-label="Nouveau groupe" title="Nouveau groupe"><x-icone nom="personnes" taille="18" /></button>@endif
        <button type="button" class="btn petit" data-ouvrir="nouveau-prive"><x-icone nom="crayon" taille="16" /> Nouveau</button>
      </div>
    </div>
    <label class="recherche-conv">
      <x-icone nom="recherche" taille="16" />
      <span class="visuellement-cache">Rechercher une conversation</span>
      <input type="search" placeholder="Rechercher une conversation" data-filtre-conv autocomplete="off">
    </label>
    <nav class="liste-conversations" data-liste-conv aria-label="Conversations{{ $totalNonLus ? ', '.pluriel($totalNonLus, 'message(s) non lu(s)') : '' }}">
      @include('messagerie._liste')
    </nav>
    @if ($conversations->count() === 1)
      <p class="conv-astuce">Pour écrire à un collègue, touchez « Nouveau ».</p>
    @endif
  </aside>

  <section class="carte fil-conv {{ $annonces ? 'fil-annonces' : '' }}" aria-labelledby="fil-titre" data-etat="/messagerie/{{ $conversation->id }}/etat" data-version="{{ $version }}">
    <header class="fil-conv-tete">
      <a href="/messagerie?liste=1" class="fil-retour saisie-btn" data-retour-liste aria-label="Toutes les conversations"><x-icone nom="retour" taille="20" /></a>
      @if ($annonces)
        @include('messagerie._avatar', ['nom' => 'Annonces', 'icone' => 'cloche', 'classe' => 'av-annonces', 'taille' => 44])
      @elseif ($conversation->type === 'groupe')
        @include('messagerie._avatar', ['nom' => $titre, 'icone' => 'personnes', 'classe' => 'av-groupe', 'taille' => 44])
      @elseif ($conversation->estClient())
        @include('messagerie._avatar', ['nom' => $titre, 'icone' => 'mallette', 'classe' => 'av-client', 'taille' => 44])
      @else
        @include('messagerie._avatar', ['nom' => $titre, 'taille' => 44])
      @endif
      <div class="fil-conv-titre">
        <h2 id="fil-titre">{{ $titre }}</h2>
        <p>
          @if ($annonces)
            Toute l'équipe · {{ $direction ? 'ce que vous publiez est envoyé à chacun' : 'publié par la direction, chacun peut répondre' }}
          @elseif ($conversation->estClient())
            <x-icone nom="oeil" taille="12" /> Le client lit ce fil depuis son espace client @if ($conversation->projet)· <a href="/projets/{{ $conversation->projet_id }}">fiche du projet</a>@endif
          @elseif ($conversation->type === 'groupe')
            {{ pluriel($conversation->membres->count(), 'membre(s)') }} · {{ $conversation->membres->pluck('name')->map(fn ($n) => \Illuminate\Support\Str::before($n, ' ') ?: $n)->sort()->implode(', ') }}
          @else
            {{ $autre ? (\App\Models\User::ROLES[$autre->role] ?? $autre->role) : '' }} · <x-icone nom="cadenas" taille="12" /> conversation privée
          @endif
        </p>
      </div>
      <div class="fil-conv-outils">
        @if ((! $annonces || $direction) && ! $conversation->estClient())
          <button type="button" class="saisie-btn" data-ouvrir="nouveau-sondage" aria-label="Nouveau sondage" title="Nouveau sondage"><x-icone nom="sondage" taille="19" /></button>
        @endif
        @if ($conversation->type === 'groupe' && $direction)
          <button type="button" class="saisie-btn" data-ouvrir="modifier-groupe" aria-label="Membres du groupe" title="Membres du groupe"><x-icone nom="reglages" taille="19" /></button>
        @endif
      </div>
    </header>

    <div class="fil-conv-messages" data-fil data-defiler-bas>
      @include('messagerie._fil')
    </div>
    <button type="button" class="nouveaux-messages" data-aller-bas hidden><x-icone nom="chevron" taille="16" /> <span>Nouveaux messages</span></button>

    @if (! $annonces || $direction)
      <div class="fil-conv-saisie">
        @include('messagerie._saisie', ['parent' => null, 'invite' => $annonces ? 'Écrire une annonce pour toute l\'équipe…' : ($conversation->estClient() ? 'Répondre au client…' : 'Écrire un message…'), 'complet' => ! $conversation->estClient()])
      </div>
    @else
      <p class="fil-conv-info"><x-icone nom="info" taille="16" /> Seule la direction publie ici. Répondez sous une annonce, ou écrivez en privé avec « Nouveau ».</p>
    @endif
  </section>
</div>

<div class="visionneuse" data-visionneuse-cadre hidden role="dialog" aria-modal="true" aria-label="Photo">
  <button type="button" class="visionneuse-fermer" data-visionneuse-fermer aria-label="Fermer"><x-icone nom="croix" taille="22" /></button>
  <img alt="">
  <a class="visionneuse-ouvrir" href="#" target="_blank" rel="noopener"><x-icone nom="telecharger" taille="16" /> Ouvrir l'original</a>
</div>

<x-panneau id="nouveau-prive" titre="Nouvelle conversation">
  <form method="post" action="/messagerie/prive">
    @csrf <input type="hidden" name="_panneau" value="nouveau-prive">
    <p class="note" style="margin-top:0">Choisissez la personne : la conversation reste entre vous deux.</p>
    <label class="recherche-conv dans-panneau"><x-icone nom="recherche" taille="16" /><span class="visuellement-cache">Filtrer</span><input type="search" placeholder="Rechercher un collègue" data-filtre-personnes autocomplete="off"></label>
    <div class="liste-choix" role="radiogroup" aria-label="Collègue">
      @foreach ($collegues as $p)
        <label class="choix-personne" data-nom="{{ mb_strtolower($p->name) }}"><input type="radio" name="user_id" value="{{ $p->id }}" required> @include('messagerie._avatar', ['nom' => $p->name, 'taille' => 36]) <span><b>{{ $p->name }}</b><small>{{ \App\Models\User::ROLES[$p->role] ?? $p->role }}</small></span></label>
      @endforeach
    </div>
    <div class="actions"><button class="btn" type="submit">Ouvrir la conversation</button></div>
  </form>
</x-panneau>

@if (! $annonces || $direction)
  <x-panneau id="nouveau-sondage" titre="Nouveau sondage">
    <form method="post" action="/messagerie/{{ $conversation->id }}/messages" data-sondage-form>
      @csrf <input type="hidden" name="_panneau" value="nouveau-sondage">
      <p class="note" style="margin-top:0">Envoyé dans « {{ $titre }} ». Chacun vote d'un clic ; vous voyez les résultats en direct.</p>
      <label>Question<input name="sondage[question]" required maxlength="300" placeholder="ex. Quelle date pour la réunion trimestrielle ?" value="{{ old('sondage.question') }}"></label>
      <fieldset class="options-sondage" data-options-sondage>
        <legend>Réponses proposées</legend>
        @foreach (old('sondage.options', ['', '', '']) as $i => $o)
          <div class="option-ligne"><input name="sondage[options][]" maxlength="150" placeholder="Réponse {{ $i + 1 }}" value="{{ $o }}" @if ($i < 2) required @endif aria-label="Réponse {{ $i + 1 }}"><button type="button" class="saisie-btn" data-option-retirer aria-label="Retirer cette réponse"><x-icone nom="croix" taille="16" /></button></div>
        @endforeach
      </fieldset>
      <button type="button" class="btn clair petit" data-option-ajouter><x-icone nom="plus" taille="16" /> Ajouter une réponse</button>
      <label class="case"><input type="checkbox" name="sondage[multiple]" value="1" @checked(old('sondage.multiple'))> Autoriser plusieurs réponses par personne</label>
      <div class="actions"><button class="btn" type="submit"><x-icone nom="sondage" taille="16" /> Lancer le sondage</button></div>
    </form>
  </x-panneau>
@endif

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
