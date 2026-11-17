{{-- Création d'une fiche, avec avertissement des doublons possibles. ProspectController::create / store. --}}
@extends('layouts.app')
@section('titre', 'Nouveau prospect')
@section('contenu')
<div class="entete"><div><h1>Nouveau prospect</h1></div></div>
<form method="post" action="/prospects" class="carte">
  @csrf
  @if ($doublons->isNotEmpty())
  <div class="message alerte"><b>Doublon possible.</b> Une fiche existe déjà avec le même nom, téléphone ou e-mail :
    <ul>@foreach ($doublons as $d)<li><a href="/prospects/{{ $d->id }}">{{ $d->nom }}</a> — {{ $d->telephone }} {{ $d->email }}</li>@endforeach</ul>
    <label style="margin-top:8px"><input type="checkbox" name="forcer" value="1">Ce n'est pas un doublon, créer quand même la fiche</label>
  </div>
  @endif
  @include('prospects._champs')
  <p><button class="btn">Enregistrer</button> <a class="btn clair" href="/prospects">Annuler</a></p>
</form>
@endsection
