@extends('layouts.nu')
@section('titre', 'Connexion')
@section('contenu')
<ol class="etapes-connexion" aria-label="Étapes de connexion">
  <li aria-current="step"><span class="num">1</span>Identifiants</li>
  <li class="trait" aria-hidden="true"></li>
  <li><span class="num">2</span>Code de vérification</li>
</ol>
<h1>Connexion à {{ \App\Support\Erp::APPLICATION }}</h1>
<p class="intro">Utilisez l'adresse e-mail que l'administrateur vous a attribuée.</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/connexion">
  @csrf
  <label>Adresse e-mail<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
  <label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn" type="submit">Se connecter <x-icone nom="fleche" taille="18" trait="2" /></button>
</form>
<div class="encadre"><x-icone nom="bouclier" taille="20" style="color:#0B1F3A;flex-shrink:0" /><span>Pour la direction, le service financier et l'administration, un code à 6 chiffres de votre application d'authentification est ensuite demandé.</span></div>
@endsection
