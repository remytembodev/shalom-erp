{{-- Fiche d'un équipement installé : caractéristiques, garantie, contrat, historique des interventions. ParcController::equipement ($e). --}}
@extends('layouts.app')
@section('titre', $e->designation)
@section('fil')<a href="/maintenance">Maintenance</a><span class="sep" aria-hidden="true">›</span><a href="/maintenance/equipements">Parc</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $e->designation }}</span>@endsection
@section('contenu')
<section class="identite">
  <span class="initiales grand"><x-icone nom="outil" taille="24" /></span>
  <div class="qui">
    <h1>{{ $e->designation }} <span class="badge {{ ['En service' => 'ok', 'En panne' => 'danger'][$e->statut] ?? '' }}">{{ $e->statut }}</span></h1>
    <p>{{ $e->tiers->nom }}@if ($e->emplacement) · {{ $e->emplacement }}@endif</p>
  </div>
  @if ($modifiable)
  <div class="actions">
    <button type="button" class="btn or" data-ouvrir="depannage"><x-icone nom="plus" taille="17" trait="2.25" />Signaler une panne</button>
    <button type="button" class="btn clair" data-ouvrir="modifier-equipement"><x-icone nom="crayon" taille="17" />Modifier</button>
  </div>
  @endif
</section>

<div class="deux">
  <section class="carte">
    <h2>Caractéristiques</h2>
    <dl class="lecture">
      <dt>Marque et modèle</dt><dd @class(['absent' => ! $e->marque && ! $e->modele])>{{ implode(' ', array_filter([$e->marque, $e->modele])) ?: 'Non renseignés' }}</dd>
      <dt>N° de série</dt><dd @class(['absent' => ! $e->numero_serie])>{{ $e->numero_serie ?: 'Non renseigné' }}</dd>
      <dt>Posé le</dt><dd @class(['absent' => ! $e->date_pose])>{{ $e->date_pose ? jour($e->date_pose) : 'Non renseigné' }}</dd>
      <dt>Garantie</dt><dd>@if ($e->fin_garantie)<span class="badge {{ $e->sousGarantie() ? 'ok' : '' }}">{{ $e->sousGarantie() ? "Jusqu'au ".jour($e->fin_garantie) : 'Terminée le '.jour($e->fin_garantie) }}</span>@else<span class="absent">Non renseignée</span>@endif</dd>
      <dt>Contrat</dt><dd @class(['absent' => ! $e->contrat])>@if ($e->contrat)<a href="/maintenance/contrats/{{ $e->contrat_id }}">{{ $e->contrat->reference }}</a> · {{ $e->contrat->statut }}@else Hors contrat @endif</dd>
      @if ($e->projet)<dt>Installé pour</dt><dd><a href="/projets/{{ $e->projet_id }}">{{ $e->projet->nom }}</a></dd>@endif
    </dl>
    @if ($e->notes)<h3>Notes</h3><p style="white-space:pre-line;margin-top:0">{{ $e->notes }}</p>@endif
  </section>
  <section class="carte">
    <h2>Historique des interventions</h2>
    @forelse ($e->interventions as $i)
      <p style="margin:0 0 8px"><a href="/interventions/{{ $i->id }}">{{ $i->numero }}</a> · {{ $i->titre }} <span class="badge {{ ['Terminée' => 'ok', 'Annulée' => ''][$i->statut] ?? 'marque' }}">{{ $i->statut }}</span>
        <br><span class="note">{{ jour($i->created_at) }} · {{ $i->libelleType() }} · {{ $i->technicien?->name ?? 'à confier' }}</span></p>
    @empty
      <p class="note" style="margin-top:0">Aucune intervention sur cet équipement.</p>
    @endforelse
  </section>
</div>

@if ($modifiable)
<x-panneau id="depannage" titre="Signaler une panne · {{ $e->designation }}">
  <form method="post" action="/interventions">@csrf<input type="hidden" name="_panneau" value="depannage">
    <input type="hidden" name="tiers_id" value="{{ $e->tiers_id }}"><input type="hidden" name="equipement_id" value="{{ $e->id }}">
    <div class="champs-panneau">
      <label>Panne signalée<input name="titre" required placeholder="Ex. : plus d'image depuis ce matin"></label>
      <label>Détails<textarea name="description" rows="3"></textarea></label>
      <fieldset class="choix-segment"><legend>Priorité</legend>@foreach (\App\Models\Intervention::PRIORITES as $p)<label><input type="radio" name="priorite" value="{{ $p }}" @checked($p === 'Normale')><span>{{ $p }}</span></label>@endforeach</fieldset>
      <div class="champs">
        <label>Confier à<select name="technicien_id"><option value="">Plus tard</option>@foreach ($techniciens as $t)<option value="{{ $t->id }}" @selected($e->contrat?->technicien_id === $t->id)>{{ $t->name }}</option>@endforeach</select></label>
        <label>Prévue le<input type="datetime-local" name="date_prevue"></label>
      </div>
      <p class="note">{{ $e->sousGarantie() || $e->contrat?->enVigueur() ? 'Cet équipement est couvert (garantie ou contrat) : le dépannage ne sera pas facturé.' : "Cet équipement n'est ni sous garantie ni sous contrat : le dépannage sera facturable." }}</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer le dépannage</button></div>
  </form>
</x-panneau>

<x-panneau id="modifier-equipement" titre="Modifier l'équipement">
  <form method="post" action="/maintenance/equipements/{{ $e->id }}">@csrf<input type="hidden" name="_panneau" value="modifier-equipement">
    <div class="champs-panneau">
      <label>Désignation<input name="designation" value="{{ old('designation', $e->designation) }}" required></label>
      <fieldset class="choix-segment"><legend>État</legend>@foreach (\App\Models\Equipement::STATUTS as $s)<label><input type="radio" name="statut" value="{{ $s }}" @checked(old('statut', $e->statut) === $s)><span>{{ $s }}</span></label>@endforeach</fieldset>
      <div class="champs">
        <label>Marque<input name="marque" value="{{ old('marque', $e->marque) }}"></label>
        <label>Modèle<input name="modele" value="{{ old('modele', $e->modele) }}"></label>
        <label>N° de série<input name="numero_serie" value="{{ old('numero_serie', $e->numero_serie) }}"></label>
        <label>Emplacement<input name="emplacement" value="{{ old('emplacement', $e->emplacement) }}"></label>
        <label>Posé le<input type="date" name="date_pose" value="{{ old('date_pose', $e->date_pose?->toDateString()) }}"></label>
        <label>Fin de garantie<input type="date" name="fin_garantie" value="{{ old('fin_garantie', $e->fin_garantie?->toDateString()) }}"></label>
        <label>Contrat<select name="contrat_id"><option value="">Hors contrat</option>@foreach ($contrats as $c)<option value="{{ $c->id }}" @selected(old('contrat_id', $e->contrat_id) == $c->id)>{{ $c->reference }} · {{ $c->objet }}</option>@endforeach</select></label>
      </div>
      <label>Notes<textarea name="notes" rows="2">{{ old('notes', $e->notes) }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif
@endsection
