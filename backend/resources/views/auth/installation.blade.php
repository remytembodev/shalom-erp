{{-- Premier lancement : création du compte administrateur. AuthController. --}}
@extends('layouts.nu')
@section('titre', 'Installation')
@section('contenu')
<h1>Première utilisation</h1>
<p class="intro">Créez le compte administrateur. Il pourra ensuite créer les autres utilisateurs.</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="/installation">
  @csrf
  <label>Nom complet<input name="name" value="{{ old('name') }}" required autocomplete="name" placeholder="Prénom et nom"></label>
  <label>Adresse e-mail<input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="Votre adresse e-mail professionnelle"></label>
  <label>Mot de passe (10 caractères minimum, lettres et chiffres)<input type="password" name="password" required minlength="10" autocomplete="new-password" placeholder="10 caractères, lettres et chiffres"></label>
  <label>Confirmer le mot de passe<input type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Le même mot de passe"></label>
  <button class="btn" type="submit">Créer le compte administrateur</button>
</form>
@endsection
