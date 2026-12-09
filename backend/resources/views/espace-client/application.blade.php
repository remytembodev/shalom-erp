{{-- Espace client : il se trouve dans l'application mobile. Page affichée après l'activation du compte ou
     sur une ancienne adresse de l'espace client. EspaceClientController::application. --}}
@extends('layouts.nu')
@section('titre', 'Espace client')
@section('accroche')
<p class="surtitre">Espace client</p>
<h2>Suivez votre projet,<br><span>depuis votre téléphone.</span></h2>
<p>Avancement étape par étape, photos du chantier, documents, factures et échanges avec votre chef de projet.</p>
@endsection
@section('contenu')
@if (session('ok'))<div class="message ok" role="status"><x-icone nom="coche" taille="18" /><span>{{ session('ok') }}</span></div>@endif
<h1>Votre espace client est dans l'application</h1>
<p class="intro">Installez l'application <b>{{ \App\Support\Erp::APPLICATION }}</b> sur votre téléphone, puis connectez-vous avec votre adresse e-mail et le mot de passe que vous avez choisi.</p>
@if ($lien)
  <a class="btn" href="{{ $lien }}" rel="noopener"><x-icone nom="telecharger" taille="18" /> Télécharger l'application</a>
@else
  <div class="encadre"><x-icone nom="info" taille="18" /><span>Votre chef de projet vous enverra le lien pour installer l'application.</span></div>
@endif
<p class="pied"><a href="/espace-client/mot-de-passe-oublie">Mot de passe oublié ?</a></p>
@endsection
