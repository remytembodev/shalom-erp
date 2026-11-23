{{-- Page d'erreur : page introuvable. --}}
@extends('errors.gabarit')
@section('code', '404')
@section('titre', "Page introuvable")
@section('message', "Cette page n'existe pas, a été déplacée, ou l'élément demandé a été retiré.")
@section('conseils')
  <li>Vérifiez l'adresse saisie.</li>
  <li>Utilisez la recherche (Ctrl K) pour retrouver un client, une facture ou un courrier.</li>
  <li>Si vous avez suivi un lien de l'application, signalez-le à l'administrateur.</li>
@endsection
