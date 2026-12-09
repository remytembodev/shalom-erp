{{-- Connexion à l'espace client (garde « client »). EspaceClientController::formulaire. --}}
@extends('layouts.nu')
@section('titre', 'Espace client')
@section('accroche')
<p class="surtitre">Espace client</p>
<h2>Suivez votre projet,<br><span>étape par étape.</span></h2>
<p>Avancement, photos du chantier, documents, factures et échanges avec votre chef de projet.</p>
@endsection
@section('contenu')
<h1>Votre espace client</h1>
<p class="intro">Connectez-vous avec l'adresse e-mail à laquelle vous avez reçu l'invitation.</p>
@if (session('ok'))<div class="message ok" role="status"><x-icone nom="coche" taille="18" /><span>{{ session('ok') }}</span></div>@endif
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/espace-client/connexion">
  @csrf
  <label>Adresse e-mail
    <span class="champ-icone"><x-icone nom="courriel" taille="18" /><input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="vous@exemple.com"></span></label>
  <label>Mot de passe
    <span class="champ-icone"><x-icone nom="cadenas" taille="18" /><input type="password" name="password" required autocomplete="current-password" placeholder="Votre mot de passe">
      <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span></label>
  <label class="case"><input type="checkbox" name="souvenir" value="1"> Rester connecté sur cet appareil</label>
  <button class="btn" type="submit">Se connecter <x-icone nom="fleche" taille="18" trait="2" /></button>
</form>
<p class="pied"><a href="/espace-client/mot-de-passe-oublie">Mot de passe oublié ?</a> · Vous faites partie de l'équipe ? <a href="/connexion">Connexion du personnel</a></p>
@endsection
