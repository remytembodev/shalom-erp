{{-- Page d'erreur 419 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '419')
@section('titre', "Page expirée")
@section('message', "Cette page a expiré.")
@section('conseils')
  <li>Rechargez la page, puis réessayez.</li>
@endsection
