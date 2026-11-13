@extends('layouts.nu')
@section('titre', 'Accès refusé')
@section('contenu')
<h1>Accès refusé</h1>
<p class="intro">{{ $exception->getMessage() ?: "Votre profil n'autorise pas cette action." }}</p>
<a class="btn" href="/">Retour au tableau de bord</a>
@endsection
