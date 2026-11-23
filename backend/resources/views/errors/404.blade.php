{{-- Page d'erreur 404 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '404')
@section('titre', "Page introuvable")
@section('message', "La page demandée n'existe pas ou n'est plus disponible.")
@section('conseils')
  <li>Vérifiez l'adresse saisie.</li>
@endsection
