{{-- Page d'erreur : trop de demandes (limitation de débit). --}}
@extends('errors.gabarit')
@section('code', '429')
@section('titre', "Trop de demandes")
@section('message', "Trop de demandes ont été envoyées en peu de temps. Par sécurité, l'accès est mis en pause un instant.")
@section('conseils')
  <li>Patientez une minute avant de réessayer.</li>
  <li>Après plusieurs mots de passe erronés, attendez quelques minutes avant une nouvelle tentative.</li>
@endsection
