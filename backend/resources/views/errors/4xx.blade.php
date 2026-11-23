{{-- Page d'erreur 4xx : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('titre', "La demande n’a pas abouti")
@section('message', "Cette demande n'a pas pu être traitée.")
@section('conseils')
  <li>Revenez en arrière et réessayez.</li>
@endsection
