{{-- Page d'erreur générique pour les autres erreurs du serveur (5xx). --}}
@extends('errors.gabarit')
@section('titre', "Service momentanément indisponible")
@section('message', "Le service ne répond pas correctement pour le moment.")
@section('conseils')
  <li>Réessayez dans quelques minutes.</li>
  <li>Si le problème persiste, transmettez la référence ci-dessous à l'administrateur.</li>
@endsection
