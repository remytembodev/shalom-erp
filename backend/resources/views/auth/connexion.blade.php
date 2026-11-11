@extends('layouts.nu')
@section('titre', 'Connexion')
@section('contenu')
<div class="connexion">
  <h1>{{ \App\Support\Erp::param('entreprise') }}</h1>
  <p class="note">Prospects, trésorerie et projets</p>
  <div class="carte">
    @if ($errors->any())<div class="message danger">{{ $errors->first() }}</div>@endif
    <form method="post" action="/connexion">
      @csrf
      <label>Adresse e-mail<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label><br>
      <label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label><br>
      <button class="btn" style="width:100%">Se connecter</button>
    </form>
  </div>
</div>
@endsection
