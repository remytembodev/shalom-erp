{{-- Politique de confidentialité : lecture publique ($accepter = false) ou acceptation obligatoire ($accepter = true). ConfidentialiteController. --}}
@extends('layouts.nu')
@section('titre', 'Politique de confidentialité')
@section('contenu')
<h1>Politique de confidentialité et d'utilisation</h1>
<p class="intro">{{ $accepter ? 'Veuillez prendre connaissance de la présente politique et l\'accepter avant d\'accéder à l\'Application.' : 'Version du '.\App\Support\Confidentialite::DATE.'.' }}</p>
@if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
<div class="politique" tabindex="0" aria-label="Texte de la politique de confidentialité">
  @foreach ($sections as [$titre, $paragraphes])
    <h2>{{ $titre }}</h2>
    @foreach ($paragraphes as $p)<p>{{ $p }}</p>@endforeach
  @endforeach
</div>
@if ($accepter)
  <form method="post" action="/confidentialite/accepter">@csrf
    <label class="case-politique"><input type="checkbox" name="lu" value="1" required>{{ \App\Support\Confidentialite::ENGAGEMENT }}</label>
    <button class="btn" type="submit" style="width:100%">Accepter et continuer</button>
  </form>
  <form method="post" action="/deconnexion">@csrf<button class="btn tertiaire" type="submit" style="width:100%;margin-top:6px">Refuser et se déconnecter</button></form>
@else
  <p class="pied"><a href="/connexion">Revenir à la connexion</a></p>
@endif
@endsection
