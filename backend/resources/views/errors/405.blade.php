{{-- Page d'erreur : action impossible à cette adresse. --}}
@extends('errors.gabarit')
@section('code', '405')
@section('titre', "Action non disponible ici")
@section('message', "Cette adresse ne permet pas cette action. Le lien est peut-être incomplet ou la page a été rechargée au mauvais moment.")
@section('conseils')
  <li>Revenez à la page précédente et refaites l'action depuis le bouton prévu.</li>
@endsection
