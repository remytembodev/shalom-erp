{{-- Page de connexion (messages volontairement identiques que le compte existe ou non). AuthController::formulaire. --}}
@extends('layouts.nu')
@section('titre', 'Connexion')
@section('contenu')
<h1>Connexion à {{ \App\Support\Erp::APPLICATION }}</h1>
<p class="intro">Connectez-vous avec votre compte professionnel.</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/connexion">
  @csrf
  <label>Adresse e-mail
    <span class="champ-icone"><x-icone nom="courriel" taille="18" /><input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="Votre adresse e-mail professionnelle"></span></label>
  <label>Mot de passe
    <span class="champ-icone"><x-icone nom="cadenas" taille="18" /><input type="password" name="password" required autocomplete="current-password" placeholder="Votre mot de passe">
      <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span></label>
  <button class="btn" type="submit">Se connecter <x-icone nom="fleche" taille="18" trait="2" /></button>
</form>
<p class="pied">Mot de passe oublié : adressez-vous à l'administrateur.<br>Vous êtes client ? Votre espace client est dans <a href="/espace-client">l'application {{ \App\Support\Erp::APPLICATION }}</a>.</p>
@endsection
