{{-- Page d'erreur 503 : texte neutre, sans rien révéler de l'application. --}}
@extends('errors.gabarit')
@section('code', '503')
@section('rafraichir', '60')
@section('titre', "Service indisponible")
@section('message', "Le service est momentanément indisponible.")
@section('conseils')
  <li>Cette page se recharge automatiquement.</li>
@endsection
@section('actions')
  <a class="btn or" href="/">Réessayer</a>
@endsection
