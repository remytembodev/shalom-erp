{{-- Page d'erreur générique pour les autres erreurs de demande (4xx). --}}
@extends('errors.gabarit')
@section('titre', "La demande n’a pas abouti")
@section('message', "Cette demande n'a pas pu être traitée.")
@section('conseils')
  <li>Revenez à la page précédente et réessayez.</li>
  <li>Si le problème persiste, signalez-le à l'administrateur.</li>
@endsection
