{{-- En-tête « entreprise » (nom, coordonnées) des documents imprimables : devis, facture, reçu, rapport. --}}
@php $e = \App\Support\Erp::params(); @endphp
<div><h1>{{ $e['entreprise'] }}</h1>
  <div class="note">{{ $e['adresse'] }}@if ($e['telephone'])<br>Tél. {{ $e['telephone'] }}@endif @if ($e['email'])<br>{{ $e['email'] }}@endif</div></div>
