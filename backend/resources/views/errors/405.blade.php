{{-- Page d'erreur 405 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '405')
@section('titre', "Demande non valide")
@section('message', "Cette demande ne peut pas être traitée.")
@section('conseils')
  <li>Revenez en arrière et réessayez.</li>
@endsection
