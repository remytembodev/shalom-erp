@extends('layouts.nu')
@section('titre', 'Installation')
@section('contenu')
<div class="connexion">
  <h1>Première utilisation</h1>
  <p class="note">Créez le compte administrateur. Il pourra ensuite créer les autres utilisateurs.</p>
  <div class="carte">
    @if ($errors->any())<div class="message danger"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="post" action="/installation">
      @csrf
      <label>Nom complet<input name="name" value="{{ old('name') }}" required></label><br>
      <label>Adresse e-mail<input type="email" name="email" value="{{ old('email') }}" required></label><br>
      <label>Mot de passe (8 caractères minimum)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label><br>
      <label>Confirmer le mot de passe<input type="password" name="password_confirmation" required autocomplete="new-password"></label><br>
      <button class="btn" style="width:100%">Créer le compte administrateur</button>
    </form>
  </div>
</div>
@endsection
