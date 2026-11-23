{{-- Page d'erreur : session expirée (formulaire resté ouvert trop longtemps). --}}
@extends('errors.gabarit')
@section('code', '419')
@section('titre', "Session expirée")
@section('message', "Par sécurité, la page est restée ouverte trop longtemps et votre saisie n'a pas été enregistrée.")
@section('conseils')
  <li>Revenez à la page précédente, rechargez-la, puis refaites la saisie.</li>
  <li>Si on vous le demande, reconnectez-vous d'abord.</li>
@endsection
