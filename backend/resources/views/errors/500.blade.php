{{-- Page d'erreur : erreur du serveur (aucun détail technique affiché ; l'administrateur est prévenu). --}}
@extends('errors.gabarit')
@section('code', '500')
@section('titre', "Une erreur est survenue")
@section('message', "L'opération n'a pas pu aboutir à cause d'un incident de notre côté. L'administrateur a été prévenu automatiquement.")
@section('conseils')
  <li>Réessayez dans quelques instants.</li>
  <li>Si l'erreur revient, notez ce que vous faisiez et transmettez la référence ci-dessous.</li>
@endsection
