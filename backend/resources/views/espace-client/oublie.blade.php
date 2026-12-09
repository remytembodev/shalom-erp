{{-- Mot de passe oublié (espace client) : même réponse que l'adresse existe ou non. --}}
@extends('layouts.nu')
@section('titre', 'Mot de passe oublié')
@section('accroche')
<p class="surtitre">Espace client</p>
<h2>Un nouveau mot de passe,<br><span>en un instant.</span></h2>
@endsection
@section('contenu')
<h1>Mot de passe oublié</h1>
<p class="intro">Indiquez votre adresse e-mail : vous recevrez un lien valable une heure pour choisir un nouveau mot de passe.</p>
@if (session('ok'))<div class="message ok" role="status"><x-icone nom="coche" taille="18" /><span>{{ session('ok') }}</span></div>@endif
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="/espace-client/mot-de-passe-oublie">
  @csrf
  <label>Adresse e-mail
    <span class="champ-icone"><x-icone nom="courriel" taille="18" /><input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></span></label>
  <button class="btn" type="submit">Recevoir le lien <x-icone nom="envoyer" taille="18" /></button>
</form>
<p class="pied">Ensuite, connectez-vous dans l'application {{ \App\Support\Erp::APPLICATION }} sur votre téléphone.</p>
@endsection
