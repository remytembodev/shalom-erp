{{-- Page d'erreur 5xx : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('titre', "Service indisponible")
@section('message', "Le service ne répond pas pour le moment.")
@section('conseils')
  <li>Réessayez dans quelques instants.</li>
  <li>Si le problème persiste, contactez votre administrateur en lui donnant la référence ci-dessous.</li>
@endsection
