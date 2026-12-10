{{-- Salle de réunion en ligne : prochaines réunions, réunion immédiate, planification, historique. ReunionController::index. --}}
@extends('layouts.app')
@section('titre', 'Réunions')
@php
  $badge = fn ($r) => ['Ouverte' => 'ok', 'À venir' => 'marque', 'Terminée' => '', 'Annulée' => 'danger'][$r->statut()] ?? '';
@endphp
@section('contenu')
<div class="entete">
  <div>
    <h1>Réunions</h1>
    <p>Réunions en ligne de l'équipe : audio, avec partage d'écran depuis un ordinateur ou un téléphone pour présenter un document.</p>
  </div>
  <div class="actions">
    <button type="button" class="btn clair" data-ouvrir="reunion-immediate"><x-icone nom="micro" taille="18" /> Réunion immédiate</button>
    <button type="button" class="btn" data-ouvrir="planifier-reunion"><x-icone nom="plus" taille="18" /> Planifier une réunion</button>
  </div>
</div>

<section class="carte liste" aria-labelledby="titre-prochaines" style="margin-bottom:16px">
  <div class="carte-tete"><h2 id="titre-prochaines">Prochaines réunions</h2></div>
  @forelse ($prochaines as $r)
    <div class="reunion-ligne">
      <div class="reunion-date" aria-hidden="true"><b>{{ $r->debut->format('d') }}</b><span>{{ ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][$r->debut->month - 1] }}</span></div>
      <div class="reunion-texte">
        <a href="/reunions/{{ $r->id }}"><b>{{ $r->titre }}</b></a>
        <small>{{ $r->horaire() }} · {{ $r->organisateur_id === auth()->id() ? 'Vous organisez' : 'Organisée par '.$r->organisateur?->name }} · {{ pluriel($r->invites->count() + 1, 'participant(s)') }}</small>
      </div>
      <span class="badge {{ $badge($r) }}">{{ $r->statut() }}</span>
      @if ($r->ouverte())
        <a class="btn petit" href="/reunions/{{ $r->id }}/salle"><x-icone nom="micro" taille="16" /> Rejoindre</a>
      @else
        <a class="btn clair petit" href="/reunions/{{ $r->id }}">Détails</a>
      @endif
    </div>
  @empty
    <x-vide icone="calendrier" titre="Aucune réunion prévue" texte="Planifiez une réunion ou ouvrez une réunion immédiate : les participants sont prévenus par notification." />
  @endforelse
</section>

@if ($passees->isNotEmpty())
  <section class="carte liste" aria-labelledby="titre-passees">
    <div class="carte-tete"><h2 id="titre-passees">Réunions passées</h2></div>
    @foreach ($passees as $r)
      <div class="reunion-ligne passee">
        <div class="reunion-date" aria-hidden="true"><b>{{ $r->debut->format('d') }}</b><span>{{ ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][$r->debut->month - 1] }}</span></div>
        <div class="reunion-texte">
          <a href="/reunions/{{ $r->id }}"><b>{{ $r->titre }}</b></a>
          <small>{{ $r->horaire() }} · {{ $r->organisateur?->name }}</small>
        </div>
        <span class="badge {{ $badge($r) }}">{{ $r->statut() }}</span>
      </div>
    @endforeach
  </section>
@endif

<x-panneau id="planifier-reunion" titre="Planifier une réunion">
  <form method="post" action="/reunions">@csrf<input type="hidden" name="_panneau" value="planifier-reunion">
    <div class="champs-panneau">@include('reunions._champs', ['panneau' => 'planifier-reunion'])</div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Planifier et inviter</button></div>
  </form>
</x-panneau>

<x-panneau id="reunion-immediate" titre="Réunion immédiate">
  <form method="post" action="/reunions">@csrf<input type="hidden" name="_panneau" value="reunion-immediate"><input type="hidden" name="maintenant" value="1">
    <div class="champs-panneau">
      <p class="note" style="margin:0">La salle s'ouvre tout de suite ; les participants reçoivent une notification pour vous rejoindre.</p>
      @include('reunions._champs', ['panneau' => 'reunion-immediate', 'immediate' => true])
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn"><x-icone nom="micro" taille="16" /> Ouvrir la salle</button></div>
  </form>
</x-panneau>
@endsection
