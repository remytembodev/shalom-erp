{{-- Fiche d'un contrat de maintenance : équipements couverts, visites, factures, modification. ParcController::contrat ($c). --}}
@extends('layouts.app')
@section('titre', $c->reference)
@section('fil')<a href="/maintenance">Maintenance</a><span class="sep" aria-hidden="true">›</span><a href="/maintenance/contrats">Contrats</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $c->reference }}</span>@endsection
@section('contenu')
@php $u = auth()->user(); $ton = ['Actif' => 'ok', 'Suspendu' => 'alerte', 'Terminé' => '']; @endphp
<section class="identite">
  <span class="initiales grand"><x-icone nom="outil" taille="24" /></span>
  <div class="qui">
    <h1>{{ $c->reference }} <span class="badge {{ $ton[$c->statut] ?? '' }}">{{ $c->statut }}</span>
      @if ($c->echu())<span class="badge danger">Échu le {{ jour($c->date_fin) }}</span>@elseif ($c->finProche())<span class="badge alerte">Échéance le {{ jour($c->date_fin) }}</span>@endif</h1>
    <p>{{ $c->tiers->nom }} · {{ $c->objet }}</p>
  </div>
  <div class="actions">
    @if ($modifiable && $c->enVigueur())<form method="post" action="/maintenance/contrats/{{ $c->id }}/visite" style="margin:0">@csrf<button class="btn clair"><x-icone nom="calendrier" taille="17" />Planifier la visite maintenant</button></form>@endif
    @if ($u->peut('tresorerie', 'w') && $c->montant > 0)<a class="btn or" href="/factures/nouvelle?contrat={{ $c->id }}"><x-icone nom="facture" taille="17" />Facturer une période</a>@endif
    @if ($modifiable && $c->date_fin && ($c->echu() || $c->finProche() || $c->statut === 'Terminé'))
      <form method="post" action="/maintenance/contrats/{{ $c->id }}/renouveler" style="margin:0" data-confirmer="Renouveler le contrat {{ $c->reference }} pour {{ $c->dureeMois() }} mois ?" data-confirmer-bouton="Renouveler">@csrf<button class="btn clair"><x-icone nom="calendrier" taille="17" />Renouveler</button></form>
    @endif
    @if ($modifiable)<button type="button" class="btn clair" data-ouvrir="modifier-contrat"><x-icone nom="crayon" taille="17" />Modifier</button>@endif
  </div>
</section>

<div class="trois">
  <section class="carte">
    <h2>Le contrat</h2>
    <dl class="lecture">
      <dt>Visites</dt><dd>{{ $c->libellePeriodicite() }}</dd>
      <dt>Prochaine visite</dt><dd @class(['absent' => ! $c->prochaine_visite])>{{ $c->prochaine_visite ? jour($c->prochaine_visite) : 'Non programmée' }}</dd>
      <dt>Période</dt><dd>du {{ jour($c->date_debut) }}{{ $c->date_fin ? ' au '.jour($c->date_fin) : ', sans échéance' }}</dd>
      <dt>Montant</dt><dd>{{ fmt($c->montant, $c->devise) }} par période</dd>
      <dt>Délai de dépannage</dt><dd @class(['absent' => ! $c->delai_intervention_heures])>{{ $c->delai_intervention_heures ? $c->delai_intervention_heures.' h' : 'Non précisé' }}</dd>
      <dt>Technicien attitré</dt><dd @class(['absent' => ! $c->technicien])>{{ $c->technicien?->name ?? 'Aucun' }}</dd>
    </dl>
    @if ($c->notes)<h3>Notes</h3><p style="white-space:pre-line;margin-top:0">{{ $c->notes }}</p>@endif
    @if ($c->montant > 0)
    @php $aFacturer = $c->periodesAFacturer(); [$prochaineDebut, $prochaineFin] = $c->prochainePeriode(); @endphp
    <h3>Facturation</h3>
    <p style="margin-top:0">@if ($aFacturer)<span class="badge alerte">{{ pluriel($aFacturer, 'période(s) à') }} facturer</span> à partir du {{ jour($prochaineDebut) }}.@else À jour : prochaine période du {{ jour($prochaineDebut) }} au {{ jour($prochaineFin) }}.@endif</p>
    @foreach ($c->factures->sortByDesc('periode_debut') as $f)<p style="margin:0 0 6px"><a href="/factures/{{ $f->id }}">{{ $f->numero }}</a>@if ($f->periode_debut) · du {{ jour($f->periode_debut) }} au {{ jour($f->periode_fin) }}@else · {{ jour($f->date) }}@endif · {{ fmt($f->total, $f->devise) }}@if ($f->annulee) <span class="badge">annulée</span>@endif</p>@endforeach
    @endif
  </section>

  <section class="carte">
    <h2>Équipements couverts <span class="note">— {{ $c->equipements->count() }}</span></h2>
    @forelse ($c->equipements as $e)
      <div class="ligne" style="margin-bottom:6px;align-items:center">
        <span style="flex:1"><a href="/maintenance/equipements/{{ $e->id }}">{{ $e->libelle() }}</a>@if ($e->numero_serie)<br><span class="note">N° {{ $e->numero_serie }}</span>@endif @if ($e->statut !== 'En service') <span class="badge {{ $e->statut === 'En panne' ? 'danger' : '' }}">{{ $e->statut }}</span>@endif</span>
        @if ($modifiable)<form method="post" action="/maintenance/contrats/{{ $c->id }}/equipements" style="margin:0">@csrf<input type="hidden" name="retirer" value="{{ $e->id }}"><button class="btn clair petit" aria-label="Retirer {{ $e->designation }} du contrat">Retirer</button></form>@endif
      </div>
    @empty
      <p class="note" style="margin-top:0">Aucun équipement rattaché.</p>
    @endforelse
    @if ($modifiable && $libres->isNotEmpty())
    <form method="post" action="/maintenance/contrats/{{ $c->id }}/equipements" style="margin-top:12px">@csrf
      <p class="note" style="margin:0 0 6px">Équipements du client hors contrat :</p>
      @foreach ($libres as $e)<label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="ajouter[]" value="{{ $e->id }}">{{ $e->libelle() }}</label>@endforeach
      <p><button class="btn clair petit">Ajouter au contrat</button></p>
    </form>
    @endif
    <p class="note"><a href="/maintenance/equipements?client={{ $c->tiers_id }}">Voir tout le parc du client</a></p>
  </section>

  <section class="carte">
    <h2>Visites et dépannages</h2>
    @forelse ($interventions as $i)
      <p style="margin:0 0 8px"><a href="/interventions/{{ $i->id }}">{{ $i->numero }}</a> · {{ $i->libelleType() }} <span class="badge {{ ['Terminée' => 'ok', 'Annulée' => ''][$i->statut] ?? 'marque' }}">{{ $i->statut }}</span>
        <br><span class="note">{{ $i->date_prevue ? $i->date_prevue->format('d/m/Y') : jour($i->created_at) }} · {{ $i->technicien?->name ?? 'à confier' }}</span></p>
    @empty
      <p class="note" style="margin-top:0">Aucune intervention pour l'instant.</p>
    @endforelse
  </section>
</div>

@if ($modifiable)
<x-panneau id="modifier-contrat" titre="Modifier le contrat {{ $c->reference }}">
  <form method="post" action="/maintenance/contrats/{{ $c->id }}">@csrf<input type="hidden" name="_panneau" value="modifier-contrat">
    <div class="champs-panneau">
      <label>Objet<input name="objet" value="{{ old('objet', $c->objet) }}" required></label>
      <fieldset class="choix-segment"><legend>Statut</legend>@foreach (\App\Models\ContratMaintenance::STATUTS as $s)<label><input type="radio" name="statut" value="{{ $s }}" @checked(old('statut', $c->statut) === $s)><span>{{ $s }}</span></label>@endforeach</fieldset>
      <div class="champs">
        <label>Visites<select name="periodicite_mois">@foreach (\App\Models\ContratMaintenance::PERIODICITES as $m => $l)<option value="{{ $m }}" @selected(old('periodicite_mois', $c->periodicite_mois) == $m)>{{ $l }}</option>@endforeach</select></label>
        <label>Délai de dépannage (heures)<input type="number" name="delai_intervention_heures" value="{{ old('delai_intervention_heures', $c->delai_intervention_heures) }}" min="1"></label>
        <label>Montant par période<input name="montant" value="{{ old('montant', $c->montant) }}" inputmode="decimal"></label>
        <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $c->devise) === $d)>{{ $d }}</option>@endforeach</select></label>
        <label>Début<input type="date" name="date_debut" value="{{ old('date_debut', $c->date_debut->toDateString()) }}" required></label>
        <label>Fin<input type="date" name="date_fin" value="{{ old('date_fin', $c->date_fin?->toDateString()) }}"></label>
        <label>Prochaine visite<input type="date" name="prochaine_visite" value="{{ old('prochaine_visite', $c->prochaine_visite?->toDateString()) }}"></label>
        <label>Technicien attitré<select name="technicien_id"><option value="">—</option>@foreach ($techniciens as $t)<option value="{{ $t->id }}" @selected(old('technicien_id', $c->technicien_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></label>
      </div>
      <label>Notes<textarea name="notes" rows="2">{{ old('notes', $c->notes) }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif
@endsection
