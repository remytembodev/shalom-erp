{{-- Page d'erreur : fichier trop volumineux. --}}
@extends('errors.gabarit')
@section('code', '413')
@section('titre', "Fichier trop volumineux")
@section('message', "Le fichier envoyé dépasse la taille autorisée (10 Mo pour une pièce jointe).")
@section('conseils')
  <li>Réduisez la photo (qualité « moyenne » sur le téléphone) ou compressez le PDF.</li>
  <li>Envoyez les pièces une par une plutôt qu'ensemble.</li>
@endsection
