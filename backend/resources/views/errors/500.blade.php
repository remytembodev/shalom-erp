{{-- Page d'erreur 500 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '500')
@section('titre', "Une erreur est survenue")
@section('message', "La demande n'a pas pu aboutir.")
@section('conseils')
  <li>Réessayez dans quelques instants.</li>
  <li>Si le problème persiste, contactez votre administrateur en lui donnant la référence ci-dessous.</li>
@endsection
