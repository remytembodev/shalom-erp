{{-- Page d'erreur : maintenance en cours (la page se recharge seule toutes les 60 secondes). --}}
@extends('errors.gabarit')
@section('code', '503')
@section('rafraichir', '60')
@section('titre', "Maintenance en cours")
@section('message', "Ekenge Pilote est en cours de mise à jour. Le service revient dans quelques minutes.")
@section('conseils')
  <li>Cette page se recharge toute seule : inutile de la quitter.</li>
  <li>Sur le téléphone, vos saisies hors ligne sont gardées et partiront au retour du service.</li>
@endsection
@section('actions')
  <a class="btn or" href="/">Réessayer maintenant</a>
@endsection
