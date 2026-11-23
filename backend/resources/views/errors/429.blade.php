{{-- Page d'erreur 429 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '429')
@section('titre', "Trop de demandes")
@section('message', "Trop de demandes ont été reçues.")
@section('conseils')
  <li>Patientez quelques instants avant de réessayer.</li>
@endsection
