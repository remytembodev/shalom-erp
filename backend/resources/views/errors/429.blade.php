{{-- Page d'erreur : trop de demandes (limitation de débit). --}}
@extends('errors.minimal-pilote')
@section('titre', 'Trop de demandes')
@section('message', "Patientez quelques instants avant de réessayer.")
