{{-- Connexion, 2e étape : code de double authentification ou code de secours. AuthController::formulaireCode. --}}
@extends('layouts.nu')
@section('titre', 'Code de vérification')
@section('contenu')
<h1>Vérification</h1>
<p class="intro">Saisissez le code à 6 chiffres de votre application d'authentification.</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/connexion/code">
  @csrf
  <label>Code<input class="code-saisie" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="123 456"></label>
  <button class="btn" type="submit">Valider</button>
</form>
<p class="pied">Téléphone perdu : saisissez un code de secours, ou adressez-vous à l'administrateur.</p>
<p class="pied"><a href="/connexion">Revenir à la connexion</a></p>
@endsection
