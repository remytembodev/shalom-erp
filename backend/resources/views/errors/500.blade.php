{{-- Page d'erreur : erreur du serveur (aucun détail technique affiché). --}}
@extends('errors.minimal-pilote')
@section('titre', 'Une erreur est survenue')
@section('message', "L'opération n'a pas pu aboutir. Réessayez dans un moment.")
