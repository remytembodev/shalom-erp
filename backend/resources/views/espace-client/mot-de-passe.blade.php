{{-- Choix du mot de passe depuis le lien reçu par e-mail (invitation ou oubli). EspaceClientController::invitation. --}}
@extends('layouts.nu')
@section('titre', 'Choisir mon mot de passe')
@section('accroche')
<p class="surtitre">Espace client</p>
<h2>Bienvenue dans<br><span>votre espace client.</span></h2>
<p>Suivez l'avancement de votre projet, les photos du chantier, vos documents et vos factures.</p>
@endsection
@section('contenu')
@if (! $c)
<h1>Lien expiré</h1>
<div class="message alerte" role="alert"><x-icone nom="alerte" taille="18" /><span>Ce lien n'est plus valable (il a déjà servi ou il a expiré).</span></div>
<p class="intro">Demandez un nouveau lien ci-dessous, ou contactez votre chef de projet pour recevoir une nouvelle invitation.</p>
<a class="btn" href="/espace-client/mot-de-passe-oublie">Recevoir un nouveau lien</a>
@else
<h1>{{ $c->active_le ? 'Nouveau mot de passe' : 'Bonjour '.$c->name }}</h1>
<p class="intro">{{ $c->active_le ? 'Choisissez votre nouveau mot de passe.' : 'Choisissez un mot de passe pour activer votre espace client ('.$c->email.').' }}</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/espace-client/invitation/{{ $jeton }}">
  @csrf
  <input type="hidden" name="email" value="{{ $c->email }}" autocomplete="username">
  <label>Mot de passe (8 caractères au moins)
    <span class="champ-icone"><x-icone nom="cadenas" taille="18" /><input type="password" name="password" required minlength="8" autofocus autocomplete="new-password">
      <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span></label>
  <label>Confirmez le mot de passe
    <span class="champ-icone"><x-icone nom="cadenas" taille="18" /><input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></span></label>
  @unless ($c->active_le)
  <label class="case"><input type="checkbox" name="accepte" value="1" required> J'ai lu la <a href="/confidentialite" target="_blank" rel="noopener">politique de confidentialité</a> et je l'accepte.</label>
  @endunless
  <button class="btn" type="submit">{{ $c->active_le ? 'Enregistrer' : 'Activer mon espace' }} <x-icone nom="fleche" taille="18" trait="2" /></button>
</form>
@endif
@endsection
