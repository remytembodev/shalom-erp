{{-- Fiche d'une réunion : horaire, ordre du jour, participants ; rejoindre, modifier, annuler ou terminer. ReunionController::show. --}}
@extends('layouts.app')
@section('titre', $reunion->titre)
@section('fil')<a href="/reunions">Réunions</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $reunion->titre }}</span>@endsection
@php
  $statut = $reunion->statut();
  $gere = $reunion->geree(auth()->user());
  $badge = ['Ouverte' => 'ok', 'À venir' => 'marque', 'Terminée' => '', 'Annulée' => 'danger'][$statut] ?? '';
  $annulable = $statut === 'À venir' || ($statut === 'Ouverte' && ! $reunion->ouverte_le);
@endphp
@section('contenu')
<div class="entete">
  <div>
    <h1>{{ $reunion->titre }} <span class="badge {{ $badge }}">{{ $statut }}</span></h1>
    <p>{{ $reunion->horaire() }} · {{ $reunion->organisateur_id === auth()->id() ? 'Vous organisez cette réunion' : 'Organisée par '.$reunion->organisateur->name }}</p>
  </div>
  <div class="actions">
    @if ($reunion->ouverte())
      <a class="btn" href="/reunions/{{ $reunion->id }}/salle"><x-icone nom="micro" taille="18" /> Rejoindre la réunion</a>
    @endif
    @if ($gere && in_array($statut, ['À venir', 'Ouverte'], true))
      <button type="button" class="btn clair" data-ouvrir="modifier-reunion"><x-icone nom="crayon" taille="16" /> Modifier</button>
    @endif
    @if ($gere && $annulable)
      <form method="post" action="/reunions/{{ $reunion->id }}/annuler" data-confirmer="Les participants seront prévenus de l'annulation." data-confirmer-titre="Annuler la réunion ?" data-confirmer-bouton="Annuler la réunion" data-danger>@csrf<button class="btn clair">Annuler la réunion</button></form>
    @elseif ($gere && $statut === 'Ouverte')
      <form method="post" action="/reunions/{{ $reunion->id }}/terminer" data-confirmer="La salle sera fermée pour tous les participants." data-confirmer-titre="Terminer la réunion ?" data-confirmer-bouton="Terminer pour tous" data-danger>@csrf<button class="btn clair">Terminer la réunion</button></form>
    @endif
  </div>
</div>

@if ($statut === 'À venir')
  <div class="message info" role="status"><x-icone nom="horloge" taille="18" /><span>La salle ouvrira le {{ \App\Support\Messagerie::jourLisible($reunion->debut) === 'Aujourd\'hui' ? 'aujourd\'hui' : \App\Support\Messagerie::jourLisible($reunion->debut) }} à {{ $reunion->debut->copy()->subMinutes(\App\Models\Reunion::AVANCE)->format('H:i') }}, 15 minutes avant le début. Vous recevrez le lien dans vos notifications.</span></div>
@endif
@if (! \App\Support\Visio::configuree() && in_array($statut, ['À venir', 'Ouverte'], true))
  <div class="message alerte" role="status"><x-icone nom="alerte" taille="18" /><span>La salle de réunion n'est pas encore configurée sur le serveur (réglages LiveKit). Prévenez l'administrateur avant l'heure de la réunion.</span></div>
@endif

<div class="grille deux">
  <section class="carte" aria-labelledby="titre-odj">
    <div class="carte-tete"><h2 id="titre-odj">Ordre du jour</h2></div>
    @if ($reunion->description)
      <p style="white-space:pre-line;margin:0">{{ $reunion->description }}</p>
    @else
      <p class="note" style="margin:0">Aucun ordre du jour n'a été noté.</p>
    @endif
    <dl style="margin-top:16px">
      <dt>Horaire</dt><dd>{{ $reunion->horaire() }}</dd>
      <dt>Durée prévue</dt><dd>{{ $reunion->duree < 60 ? $reunion->duree.' min' : intdiv($reunion->duree, 60).' h'.($reunion->duree % 60 ? ' '.($reunion->duree % 60) : '') }}</dd>
      <dt>Format</dt><dd>Audio, avec partage d'écran</dd>
    </dl>
  </section>
  <section class="carte liste" aria-labelledby="titre-participants">
    <div class="carte-tete"><h2 id="titre-participants">Participants <span class="note">({{ $reunion->invites->count() + 1 }})</span></h2></div>
    <div class="participant-ligne">
      @include('messagerie._avatar', ['nom' => $reunion->organisateur->name, 'taille' => 36])
      <span><b>{{ $reunion->organisateur->name }}</b><small>{{ $reunion->organisateur->libelleRole() }} · organisateur</small></span>
    </div>
    @foreach ($reunion->invites as $i)
      <div class="participant-ligne">
        @include('messagerie._avatar', ['nom' => $i->name, 'taille' => 36])
        <span><b>{{ $i->name }}</b><small>{{ $i->libelleRole() }}{{ $i->pivot->rejoint_le ? ' · a rejoint la réunion' : '' }}</small></span>
      </div>
    @endforeach
  </section>
</div>

@if ($gere && in_array($statut, ['À venir', 'Ouverte'], true))
<x-panneau id="modifier-reunion" titre="Modifier la réunion">
  <form method="post" action="/reunions/{{ $reunion->id }}">@csrf<input type="hidden" name="_panneau" value="modifier-reunion">
    <div class="champs-panneau">@include('reunions._champs', ['panneau' => 'modifier-reunion'])</div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer et prévenir</button></div>
  </form>
</x-panneau>
@endif
@endsection
