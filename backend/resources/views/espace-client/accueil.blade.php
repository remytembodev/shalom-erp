{{-- Liste des projets du client. EspaceClientController::accueil. --}}
@extends('layouts.client')
@section('titre', 'Mes projets')
@section('contenu')
<h1>Bonjour {{ $c->name }}</h1>
<p class="note">Vos projets avec {{ \App\Support\Erp::param('entreprise') }}.</p>
@forelse ($projets as $p)
<a class="ec-projet carte" href="/espace-client/projets/{{ $p['id'] }}">
  @if ($p['photo'])<img class="ec-vignette" src="/espace-client/photos/{{ $p['photo'] }}" alt="" loading="lazy">@endif
  <div class="ec-projet-corps">
    <div class="ec-ligne"><h2>{{ $p['nom'] }}</h2>
      @if (($nonLus[$p['id']] ?? 0) > 0)<span class="badge alerte">{{ pluriel($nonLus[$p['id']], 'nouveau(x) message(s)') }}</span>@endif
      <span class="badge {{ $p['statut'] === 'Terminé' ? 'ok' : 'marque' }}">{{ $p['statut'] }}</span></div>
    <div class="ec-jauge" role="progressbar" aria-valuenow="{{ $p['avancement'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $p['avancement'] }}%"></span></div>
    <p class="note"><b>{{ $p['avancement'] }} %</b>
      @if ($p['etape']) · Étape : {{ $p['etape'] }} @endif
      @if ($p['etapes']['total']) · {{ $p['etapes']['terminees'] }}/{{ $p['etapes']['total'] }} étapes terminées @endif
      @if ($p['fin']) · Fin prévue : {{ jour($p['fin']) }} @endif</p>
  </div>
</a>
@empty
<div class="carte vide"><p>Aucun projet n'est encore partagé avec vous. Votre chef de projet vous préviendra dès qu'il le sera.</p></div>
@endforelse
@endsection
