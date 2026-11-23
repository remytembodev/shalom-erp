{{-- Page d'erreur : accès refusé (le message précis de l'application s'affiche s'il existe). --}}
@extends('errors.gabarit')
@section('code', '403')
@section('titre', "Accès refusé")
@section('message', "Votre profil ne permet pas d'accéder à cette page ou de faire cette action.")
@section('conseils')
  <li>Vérifiez que vous êtes connecté avec le bon compte.</li>
  <li>Si vous pensez devoir y accéder, demandez à l'administrateur d'ajuster vos droits.</li>
@endsection
