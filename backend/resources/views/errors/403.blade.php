{{-- Page d'erreur 403 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '403')
@section('titre', "Accès refusé")
@section('message', "Vous n'avez pas accès à cette page.")
@section('conseils')
  <li>Si vous pensez qu'il s'agit d'une erreur, contactez votre administrateur.</li>
@endsection
