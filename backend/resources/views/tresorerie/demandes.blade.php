{{-- Demandes de dépense : suivi, validation et décaissement selon les droits. DemandeController::index. --}}
@extends('layouts.app')
@section('titre', 'Demandes de dépense')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Dépenses</span>@endsection
@section('contenu')
@php $u = auth()->user(); @endphp
<div class="entete"><div><h1>Demandes de dépense</h1><p>Vos demandes de dépense et leur suivi.</p></div>
  <div class="actions"><button type="button" class="btn or" data-ouvrir="nouvelle-demande"><x-icone nom="plus" taille="17" trait="2.25" />Nouvelle demande</button></div></div>
<x-panneau id="nouvelle-demande" titre="Nouvelle demande de dépense">
  <form method="post" action="/demandes" enctype="multipart/form-data">@csrf<input type="hidden" name="_panneau" value="nouvelle-demande">
    <div class="champs-panneau">
      <div class="champs">
        <label>Montant<input name="montant" value="{{ old('montant') }}" inputmode="decimal" placeholder="0,00" required style="font-size:1.1rem;font-weight:700"></label>
        <label>Devise<select name="devise"><option>USD</option><option @selected(old('devise') === 'CDF')>CDF</option></select></label>
      </div>
      <label>Motif<input name="motif" value="{{ old('motif') }}" placeholder="Location d'une nacelle pour la pose des caméras" required></label>
      <label>Catégorie<select name="categorie_id"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('categorie_id') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
      <div class="champs">
        <label>Projet<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected(old('projet_id') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <label>Poste budgétaire<select name="poste"><option value="">—</option>@foreach (\App\Models\Projet::POSTES as $po)<option @selected(old('poste') === $po)>{{ $po }}</option>@endforeach</select></label>
      </div>
      <label>Justificatif (photo ou PDF du devis, du reçu — facultatif)<input type="file" name="justificatif" accept="image/*,.pdf" capture="environment"></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Envoyer la demande</button></div>
  </form>
</x-panneau>
<div class="carte liste"><div class="defile"><table data-triable>
  <thead><tr><th>N°</th><th>Date</th><th>Demandeur</th><th>Motif</th><th>Projet</th><th class="n">Montant</th><th>Statut</th><th data-sans-tri><span class="visuellement-cache">Décision</span></th></tr></thead><tbody>
  @forelse ($demandes as $d)
  <tr><td class="note">{{ $d->id }}</td><td data-valeur="{{ $d->date?->format('Ymd') }}">{{ jour($d->date) }}</td><td><div class="cellule-nom" style="min-width:0"><x-initiales :nom="$d->demandeur?->name" />{{ $d->demandeur?->name }}</div></td><td>{{ $d->motif }}<div class="note">{{ $d->categorie?->nom }}@if ($d->justificatif) · <a href="/demandes/{{ $d->id }}/justificatif" target="_blank">Justificatif</a>@endif</div>@if ($d->motif_rejet)<div class="note" style="color:var(--danger)">Rejet : {{ $d->motif_rejet }}</div>@endif</td><td>{{ $d->projet?->nom }}</td>
    <td class="n">{{ fmt($d->montant, $d->devise) }}</td>
    <td><span class="badge {{ ['En attente' => 'alerte', 'Approuvée' => 'marque', 'Rejetée' => 'danger', 'Payée' => 'ok'][$d->statut] ?? '' }}">{{ $d->statut }}</span>@if ($d->valideur)<div class="note">par {{ $d->valideur->name }}</div>@endif</td>
    <td>
      @php $refusV = $d->refusValidation($u); $refusD = $d->refusDecaissement($u); @endphp
      @if ($d->statut === 'En attente' && ! $refusV)
      <form class="ligne" method="post" action="/demandes/{{ $d->id }}/decision" style="min-width:220px">@csrf
        <label class="visuellement-cache" for="rejet-{{ $d->id }}">Motif en cas de rejet</label>
        <input id="rejet-{{ $d->id }}" name="motif_rejet" placeholder="Motif si vous rejetez" style="margin:0;min-height:36px;flex:1 1 140px">
        <button class="btn clair petit" name="decision" value="Approuvée">Approuver</button><button class="btn danger petit" name="decision" value="Rejetée">Rejeter</button></form>
      @elseif ($d->statut === 'En attente' && $u->peut('valider'))
        <span class="note"><x-icone nom="cadenas" taille="13" /> Votre demande : un autre valideur doit l'approuver.</span>
      @elseif ($d->statut === 'Approuvée' && ! $refusD)
      <form class="ligne" method="post" action="/demandes/{{ $d->id }}/payer" data-confirmer="Le montant sortira du compte choisi et la demande passera en « Payée »." data-confirmer-titre="Décaisser {{ fmt($d->montant, $d->devise) }} ?" data-confirmer-bouton="Décaisser">@csrf
        <select name="compte_id" style="width:auto" aria-label="Compte de paiement">@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</select><button class="btn clair petit">Décaisser</button></form>
      @elseif ($d->statut === 'Approuvée' && $u->peut('tresorerie', 'w'))
        <span class="note"><x-icone nom="cadenas" taille="13" /> {{ $d->demandeur_id === $u->id ? 'Votre demande : une autre personne habilitée doit la décaisser.' : "Vous l'avez approuvée : une autre personne doit la décaisser." }}</span>
      @elseif ($d->statut === 'Payée' && $d->operation?->user)
        <span class="note">Décaissée par {{ $d->operation->user->name }}</span>
      @endif
      {{-- Décision prise par erreur : l'administrateur remet la demande en attente (une demande payée : annuler d'abord le décaissement) --}}
      @if ($u->estAdmin() && in_array($d->statut, ['Approuvée', 'Rejetée'], true) && ! $d->operation_id)
      <form method="post" action="/demandes/{{ $d->id }}/rouvrir" data-confirmer="La décision sera effacée et la demande repartira en validation." data-confirmer-titre="Remettre la demande n° {{ $d->id }} en attente ?" style="margin-top:6px">@csrf<button class="btn clair petit">Remettre en attente</button></form>
      @endif
    </td></tr>
  @empty <tr data-fixe><td colspan="8"><x-vide icone="billet" titre="Aucune demande de dépense" texte="Les demandes envoyées depuis le web ou le téléphone apparaîtront ici."><button type="button" class="btn clair petit" data-ouvrir="nouvelle-demande">Nouvelle demande</button></x-vide></td></tr>
  @endforelse
</tbody></table></div></div>
@endsection
