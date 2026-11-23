{{-- Page d'erreur : connexion requise. --}}
@extends('errors.gabarit')
@section('code', '401')
@section('titre', "Connexion requise")
@section('message', "Cette page est réservée aux utilisateurs connectés.")
@section('conseils')
  <li>Connectez-vous avec votre compte professionnel.</li>
  <li>Après 30 minutes sans activité, la déconnexion est automatique : c'est normal.</li>
@endsection
@section('actions')
  <a class="btn or" href="/connexion">Se connecter</a>
@endsection
