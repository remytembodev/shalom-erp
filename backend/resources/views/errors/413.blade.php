{{-- Page d'erreur 413 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '413')
@section('titre', "Envoi trop volumineux")
@section('message', "Les données envoyées sont trop volumineuses.")
@section('conseils')
  <li>Réduisez la taille de l'envoi, puis réessayez.</li>
@endsection
