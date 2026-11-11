@extends('layouts.nu')
@section('titre', 'Accès refusé')
@section('contenu')
<div class="connexion"><div class="carte"><h1>Accès refusé</h1><p>{{ $exception->getMessage() ?: "Votre profil n'autorise pas cette action." }}</p><a class="btn" href="/">Retour au tableau de bord</a></div></div>
@endsection
