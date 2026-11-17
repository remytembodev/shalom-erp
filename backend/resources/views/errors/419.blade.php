{{-- Page d'erreur : session expirée (formulaire resté ouvert trop longtemps). --}}
@extends('errors.minimal-pilote')
@section('titre', 'Session expirée')
@section('message', "Votre session a expiré. Rechargez la page et recommencez.")
