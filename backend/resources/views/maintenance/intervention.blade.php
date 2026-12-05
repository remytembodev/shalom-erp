{{-- Fiche d'une intervention : planification, déroulé, rapport, photos, signature du client, bon et facturation. InterventionController::show ($i). --}}
@extends('layouts.app')
@section('titre', $i->numero)
@section('fil')<a href="/maintenance">Maintenance</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $i->numero }}</span>@endsection
@section('contenu')
@php
  $u = auth()->user();
  $modifiable = $i->modifiablePar($u);
  $saisie = $i->saisissablePar($u);
  $peutSigner = ! $i->signature && in_array($i->statut, ['En cours', 'Terminée'], true) && ($i->technicien_id === $u->id || $modifiable);
  $tonStatut = ['Nouvelle' => 'alerte', 'Planifiée' => 'marque', 'En cours' => 'marque', 'Terminée' => 'ok', 'Annulée' => ''];
  $e = $i->equipement;
@endphp
<section class="identite">
  <span class="initiales grand"><x-icone nom="outil" taille="24" /></span>
  <div class="qui">
    <h1>{{ $i->numero }} <span class="badge {{ $tonStatut[$i->statut] ?? '' }}">{{ $i->statut }}</span>
      @if ($i->priorite === 'Urgente')<span class="badge danger">Urgent</span>@endif
      @if ($i->enRetard())<span class="badge danger">En retard</span>@endif
      @if ($i->delaiDepasse())<span class="badge danger">Délai promis dépassé</span>@endif</h1>
    <p>{{ $i->libelleType() }} · {{ $i->tiers->nom }} · {{ $i->titre }}</p>
  </div>
  <div class="actions">
    @if ($saisie && in_array($i->statut, ['Nouvelle', 'Planifiée'], true))
      <form method="post" action="/interventions/{{ $i->id }}/demarrer" style="margin:0">@csrf<button class="btn or"><x-icone nom="coche" taille="17" />Démarrer l'intervention</button></form>
    @endif
    @if ($i->statut === 'Terminée')
      <a class="btn clair" href="/interventions/{{ $i->id }}/bon" target="_blank"><x-icone nom="facture" taille="17" />Bon d'intervention</a>
      @if ($i->technicien_id === $u->id || $u->peut('maintenance', 'w'))<form method="post" action="/interventions/{{ $i->id }}/envoyer" style="margin:0">@csrf<button class="btn clair"><x-icone nom="courriel" taille="17" />Envoyer au client</button></form>@endif
    @endif
    @if ($i->facturable() && $u->peut('tresorerie', 'w'))<a class="btn or" href="/factures/nouvelle?intervention={{ $i->id }}"><x-icone nom="facture" taille="17" />Facturer</a>@endif
    @if ($modifiable && $i->ouverte())<button type="button" class="btn clair" data-ouvrir="planifier"><x-icone nom="calendrier" taille="17" />Planifier</button>@endif
  </div>
</section>

<div class="trois">
  <section class="carte">
    <h2>Le client</h2>
    <dl class="lecture">
      <dt>Client</dt><dd><b>{{ $i->tiers->nom }}</b>@if ($i->tiers->telephone)<br><a href="tel:{{ $i->tiers->telephone }}">{{ $i->tiers->telephone }}</a>@endif @if ($i->tiers->adresse)<br>{{ $i->tiers->adresse }}@endif</dd>
      <dt>Équipement</dt><dd @class(['absent' => ! $e])>@if ($e)@if ($u->peut('maintenance'))<a href="/maintenance/equipements/{{ $e->id }}">{{ $e->libelle() }}</a>@else{{ $e->libelle() }}@endif @if ($e->numero_serie)<br><span class="note">N° de série {{ $e->numero_serie }}</span>@endif @else Non précisé @endif</dd>
      @if ($limite = $i->echeanceDelai())<dt>Délai promis</dt><dd>arrivée avant le {{ $limite->format('d/m/Y à H:i') }} ({{ $i->contrat->delai_intervention_heures }} h)</dd>@endif
      <dt>Prise en charge</dt><dd>@if ($i->couverte)<span class="badge ok">Couverte</span> @if ($i->contrat)contrat {{ $i->contrat->reference }}@elseif ($e?->sousGarantie())garantie jusqu'au {{ jour($e->fin_garantie) }}@endif @else<span class="badge alerte">Facturable</span>@endif</dd>
      <dt>Technicien</dt><dd @class(['absent' => ! $i->technicien])>{{ $i->technicien?->name ?? 'À confier' }}</dd>
      <dt>Prévue le</dt><dd @class(['absent' => ! $i->date_prevue])>{{ $i->date_prevue ? $i->date_prevue->format('d/m/Y à H:i') : 'Non planifiée' }}</dd>
      @if ($i->debut_le)<dt>Arrivée</dt><dd>{{ $i->debut_le->format('d/m/Y à H:i') }}</dd>@endif
      @if ($i->terminee_le)<dt>Fin</dt><dd>{{ $i->terminee_le->format('d/m/Y à H:i') }}</dd>@endif
      @if ($facture)<dt>Facture</dt><dd><a href="/factures/{{ $facture->id }}">{{ $facture->numero }}</a></dd>@endif
      <dt>Enregistrée par</dt><dd>{{ $i->auteur?->name ?? 'Contrat (automatique)' }} · {{ jour($i->created_at) }}</dd>
    </dl>
    @if ($i->description)<h3>Problème signalé</h3><p style="white-space:pre-line;margin-top:0">{{ $i->description }}</p>@endif
  </section>

  <section class="carte">
    <h2>Travaux réalisés</h2>
    @if ($saisie && $i->statut !== 'Terminée')
      <form method="post" action="/interventions/{{ $i->id }}/terminer">@csrf
        <label>Rapport<textarea name="rapport" rows="6" required placeholder="Diagnostic, pièces remplacées, réglages, conseils donnés au client">{{ old('rapport', $i->rapport) }}</textarea></label>
        @if ($e)<label>État de l'équipement après l'intervention<select name="etat_equipement">@foreach (\App\Models\Equipement::STATUTS as $s)<option @selected(old('etat_equipement', 'En service') === $s)>{{ $s }}</option>@endforeach</select></label>@endif
        <p><button class="btn">Terminer l'intervention</button></p>
      </form>
    @elseif ($i->rapport)
      <p style="white-space:pre-line;margin-top:0">{{ $i->rapport }}</p>
    @else
      <p class="note" style="margin-top:0">Le rapport sera rédigé par le technicien à la fin de l'intervention.</p>
    @endif

    <h3>Signature du client</h3>
    @if ($i->signature)
      <img src="/interventions/{{ $i->id }}/signature" alt="Signature de {{ $i->signataire }}" style="max-width:100%;height:90px;border:1px solid var(--trait);border-radius:10px;background:#fff">
      <p class="note">Signé par <b>{{ $i->signataire }}</b> le {{ $i->signee_le->format('d/m/Y à H:i') }}</p>
    @elseif ($peutSigner)
      <form method="post" action="/interventions/{{ $i->id }}/signer" data-signature>@csrf
        <input type="hidden" name="traits">
        {{-- Pas encore terminée : le rapport et l'état saisis au-dessus partent avec la signature (recopiés à l'envoi) --}}
        @if ($i->statut !== 'Terminée')<input type="hidden" name="rapport" value="{{ $i->rapport }}" data-recopier><input type="hidden" name="etat_equipement" value="" data-recopier>@endif
        <p class="note" style="margin-top:0">Le client signe ci-dessous, au doigt ou à la souris.</p>
        <canvas class="pave-signature" width="600" height="200" aria-label="Zone de signature du client"></canvas>
        <p style="margin:6px 0"><button type="button" class="btn clair petit" data-effacer>Effacer</button></p>
        <label>Nom du signataire<input name="signataire" required placeholder="Prénom et nom du client ou de son représentant"></label>
        <label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="envoyer" value="1" @checked($i->tiers->email)>Envoyer le bon au client par e-mail{{ $i->tiers->email ? ' ('.$i->tiers->email.')' : ' (aucune adresse sur sa fiche)' }}</label>
        <p><button class="btn">Valider la signature</button></p>
      </form>
    @else
      <p class="note" style="margin-top:0">{{ $i->statut === 'Annulée' ? 'Intervention annulée.' : "Le client signera le bon une fois l'intervention démarrée." }}</p>
    @endif
  </section>

  <section class="carte">
    <h2>Photos</h2>
    @forelse ($i->photos as $p)
      <p style="margin:0 0 8px;display:flex;gap:8px;align-items:center"><x-icone nom="oeil" taille="16" /><a href="/documents/{{ $p->id }}?voir=1" target="_blank">{{ $p->nom }}</a><span class="note">{{ $p->user?->name }}</span></p>
    @empty
      <p class="note" style="margin-top:0">Aucune photo.</p>
    @endforelse
    @if ($i->technicien_id === $u->id || $modifiable)
    <form method="post" action="/interventions/{{ $i->id }}/photos" enctype="multipart/form-data">@csrf
      <label>Ajouter une photo (avant, pendant, après)<input type="file" name="justificatif" accept="image/*" required></label>
      <label>Légende<input name="legende" placeholder="Ex. : câble remplacé"></label>
      <p><button class="btn clair petit">Ajouter la photo</button></p>
    </form>
    @endif
    @if ($e && $e->interventions->count() > 1)
    <h3>Historique de l'équipement</h3>
    @foreach ($e->interventions->where('id', '!=', $i->id)->take(8) as $h)
      <p style="margin:0 0 6px"><a href="/interventions/{{ $h->id }}">{{ $h->numero }}</a> · {{ $h->titre }}<br><span class="note">{{ jour($h->created_at) }} · {{ $h->statut }}</span></p>
    @endforeach
    @endif
  </section>
</div>

@if ($modifiable && $i->ouverte())
<x-panneau id="planifier" titre="Planifier l'intervention {{ $i->numero }}">
  <form method="post" action="/interventions/{{ $i->id }}">@csrf<input type="hidden" name="_panneau" value="planifier">
    <div class="champs-panneau">
      <label>Objet<input name="titre" value="{{ old('titre', $i->titre) }}" required></label>
      <label>Détails<textarea name="description" rows="3">{{ old('description', $i->description) }}</textarea></label>
      <fieldset class="choix-segment"><legend>Priorité</legend>
        @foreach (\App\Models\Intervention::PRIORITES as $p)<label><input type="radio" name="priorite" value="{{ $p }}" @checked(old('priorite', $i->priorite) === $p)><span>{{ $p }}</span></label>@endforeach
      </fieldset>
      <div class="champs">
        <label>Technicien<select name="technicien_id"><option value="">À confier</option>@foreach ($techniciens as $t)<option value="{{ $t->id }}" @selected(old('technicien_id', $i->technicien_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></label>
        <label>Prévue le<input type="datetime-local" name="date_prevue" value="{{ old('date_prevue', $i->date_prevue?->format('Y-m-d\TH:i')) }}"></label>
      </div>
      <p class="note">Le technicien est prévenu dès qu'une intervention lui est confiée.</p>
    </div>
    <div class="panneau-pied">
      <button class="btn danger clair" name="annuler" value="1" formnovalidate data-confirmer="L'intervention restera visible, marquée annulée." data-confirmer-titre="Annuler l'intervention {{ $i->numero }} ?" data-confirmer-bouton="Annuler l'intervention" data-danger>Annuler l'intervention</button>
      <button type="button" class="btn clair" data-fermer>Fermer</button><button class="btn">Enregistrer</button>
    </div>
  </form>
</x-panneau>
@endif
@endsection
