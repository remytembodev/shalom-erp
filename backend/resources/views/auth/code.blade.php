@extends('layouts.nu')
@section('titre', 'Code de vérification')
@section('contenu')
<ol class="etapes-connexion" aria-label="Étapes de connexion">
  <li class="fait"><span class="num"><x-icone nom="coche" taille="14" trait="3" /></span>Identifiants</li>
  <li class="trait" aria-hidden="true"></li>
  <li aria-current="step"><span class="num">2</span>Code de vérification</li>
</ol>
<h1>Vérification</h1>
<p class="intro">Ouvrez votre application d'authentification et saisissez le code à 6 chiffres affiché pour « {{ \App\Support\Erp::param('entreprise') }} ».</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/connexion/code">
  @csrf
  <label>Code<input class="code-saisie" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus></label>
  <button class="btn" type="submit">Valider</button>
</form>
<div class="encadre"><x-icone nom="info" taille="20" style="color:#0B1F3A;flex-shrink:0" /><span>Téléphone perdu ? Saisissez à la place l'un de vos codes de secours (format XXXXX-XXXXX). Sans code de secours, demandez à l'administrateur de réinitialiser votre double authentification.</span></div>
<p class="pied"><a href="/connexion">Revenir à la connexion</a></p>
@endsection
