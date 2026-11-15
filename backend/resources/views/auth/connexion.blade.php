@extends('layouts.nu')
@section('titre', 'Connexion')
@section('contenu')
<h1>Connexion à {{ \App\Support\Erp::APPLICATION }}</h1>
<p class="intro">Connectez-vous avec votre compte professionnel.</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/connexion">
  @csrf
  <label>Adresse e-mail<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
  <label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn" type="submit">Se connecter <x-icone nom="fleche" taille="18" trait="2" /></button>
</form>
<p class="pied">Mot de passe oublié : adressez-vous à l'administrateur.</p>
@endsection
