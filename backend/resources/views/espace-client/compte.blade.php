{{-- Mon compte (espace client) : coordonnées, mot de passe, notifications. EspaceClientController::compte. --}}
@extends('layouts.client')
@section('titre', 'Mon compte')
@section('contenu')
<a class="ec-retour" href="/espace-client"><x-icone nom="retour" taille="16" /> Mes projets</a>
<h1>Mon compte</h1>
<section class="carte">
  <h2>Mes informations</h2>
  <dl class="ec-infos">
    <dt>Nom</dt><dd>{{ $c->name }}</dd>
    <dt>Adresse e-mail</dt><dd>{{ $c->email }}</dd>
    @if ($c->telephone)<dt>Téléphone</dt><dd>{{ $c->telephone }}</dd>@endif
    <dt>Société</dt><dd>{{ $c->tiers?->nom }}</dd>
  </dl>
  <p class="note">Pour modifier ces informations, écrivez à votre chef de projet.</p>
</section>
<section class="carte">
  <h2>Notifications</h2>
  <form method="post" action="/espace-client/compte/notifications">
    @csrf
    <label class="case"><input type="checkbox" name="notifications_email" value="1" @checked($c->notifications_email)> Recevoir un e-mail à chaque nouvelle du projet ou réponse de l'équipe</label>
    <label class="case"><input type="checkbox" name="notifications_push" value="1" @checked($c->notifications_push)> Recevoir une notification sur mon téléphone (application)</label>
    <button class="btn clair" type="submit">Enregistrer</button>
  </form>
</section>
<section class="carte">
  <h2>Changer mon mot de passe</h2>
  <form method="post" action="/espace-client/compte/mot-de-passe" class="ec-form">
    @csrf
    <input type="hidden" name="email" value="{{ $c->email }}" autocomplete="username">
    <label>Mot de passe actuel<input type="password" name="actuel" required autocomplete="current-password"></label>
    <label>Nouveau mot de passe (8 caractères au moins)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Confirmez le nouveau mot de passe<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
    <button class="btn" type="submit">Changer le mot de passe</button>
  </form>
</section>
@endsection
