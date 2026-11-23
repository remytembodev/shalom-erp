{{-- Page d'erreur 401 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '401')
@section('titre', "Connexion requise")
@section('message', "Vous devez être connecté pour accéder à cette page.")
@section('conseils')
  <li>Connectez-vous, puis réessayez.</li>
@endsection
@section('actions')
  <a class="btn or" href="/connexion">Se connecter</a>
@endsection
