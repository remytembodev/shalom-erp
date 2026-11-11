@extends('layouts.nu')
@section('titre', 'Code de vérification')
@section('contenu')
<div class="connexion">
  <h1>Vérification</h1>
  <p class="note">Ouvrez votre application d'authentification et saisissez le code à 6 chiffres affiché pour « {{ \App\Support\Erp::param('entreprise') }} ».</p>
  <div class="carte">
    @if ($errors->any())<div class="message danger">{{ $errors->first() }}</div>@endif
    <form method="post" action="/connexion/code">
      @csrf
      <label>Code<input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus style="font-size:1.4rem;letter-spacing:.3em;text-align:center"></label><br>
      <button class="btn" style="width:100%">Valider</button>
    </form>
    <p class="note" style="margin-top:14px">Téléphone perdu ? Saisissez à la place l'un de vos codes de secours (format XXXXX-XXXXX). Sans code de secours, demandez à l'administrateur de réinitialiser votre double authentification.</p>
  </div>
  <p><a href="/connexion">Revenir à la connexion</a></p>
</div>
@endsection
