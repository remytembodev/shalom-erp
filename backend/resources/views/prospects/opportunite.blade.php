{{-- Fiche d'une opportunité : étape, montant, devis. OpportuniteController::show ($o). --}}
@extends('layouts.app')
@section('titre', $o->titre)
@section('contenu')
<div class="entete">
  <div><h1>{{ $o->titre }} <span class="badge {{ $o->etape === 'Gagné' ? 'ok' : ($o->etape === 'Perdu' ? 'danger' : 'marque') }}">{{ $o->etape }}</span></h1>
    <p><a href="/prospects/{{ $o->tiers_id }}">{{ $o->tiers->nom }}</a> · {{ fmt($o->montant, $o->devise) }} · Commercial : {{ $o->commercial?->name ?? '—' }}</p></div>
  <a class="btn clair" href="/pipeline">Retour au pipeline</a>
</div>
@if ($projet)<div class="message ok">Projet créé : <a href="/projets/{{ $projet->id }}"><b>{{ $projet->nom }}</b></a></div>@endif
@if ($o->etape === 'Perdu')<div class="message danger">Opportunité perdue — motif : {{ $o->motif_perte }}</div>@endif
<div class="deux">
<div>
  @if ($modifiable && $o->etape !== 'Gagné')
  <div class="carte">
    <h2>Faire avancer</h2>
    <form class="ligne" method="post" action="/opportunites/{{ $o->id }}/etape">@csrf
      <label>Étape<select name="etape">@foreach (\App\Models\Opportunite::ETAPES as $e)<option @selected($o->etape === $e)>{{ $e }}</option>@endforeach</select></label>
      <label>Motif (si perdu)<select name="motif_perte"><option value="">—</option>@foreach (\App\Models\Opportunite::MOTIFS as $m)<option @selected($o->motif_perte === $m)>{{ $m }}</option>@endforeach</select></label>
      <button class="btn clair">Valider</button>
    </form>
    <p class="note">Passer à « Gagné » transforme le prospect en client et crée le projet avec ses jalons de facturation.</p>
  </div>
  @endif
  <div class="carte">
    <h2>Détails</h2>
    @if ($modifiable && $o->ouverte())
    <form method="post" action="/opportunites/{{ $o->id }}">@csrf
      <div class="champs">
        <label class="large">Intitulé<input name="titre" value="{{ $o->titre }}" required placeholder="Ex. : Vidéosurveillance du siège"></label>
        <label class="large">Service demandé<input name="service" value="{{ $o->service }}" placeholder="Ex. : Installation de caméras"></label>
        <label>Montant estimé<input name="montant" value="{{ $o->montant }}" inputmode="decimal" required placeholder="0,00"></label>
        <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected($o->devise === $d)>{{ $d }}</option>@endforeach</select></label>
        <label>Probabilité (%)<input type="number" name="probabilite" value="{{ $o->probabilite }}" min="0" max="100" required></label>
        <label>Conclusion prévue<input type="date" name="date_prevue" value="{{ $o->date_prevue?->toDateString() }}"></label>
      </div><p><button class="btn clair">Mettre à jour</button></p>
    </form>
    @else
    <dl><dt>Service</dt><dd>{{ $o->service ?: '—' }}</dd><dt>Montant</dt><dd>{{ fmt($o->montant, $o->devise) }}</dd><dt>Probabilité</dt><dd>{{ $o->probabilite }} %</dd><dt>Conclusion prévue</dt><dd>{{ jour($o->date_prevue) }}</dd></dl>
    @endif
  </div>
</div>
<div class="carte">
  <h2>Devis</h2>
  @forelse ($o->devis as $d)
    <p style="margin:0 0 8px"><a href="/devis/{{ $d->id }}"><b>{{ $d->numero }}</b></a> du {{ jour($d->date) }} — {{ fmt($d->total, $d->devise) }}
    <span class="badge {{ $d->statut === 'Accepté' ? 'ok' : ($d->statut === 'Refusé' ? 'danger' : '') }}">{{ $d->statut }}</span></p>
  @empty <p class="note">Aucun devis pour cette opportunité.</p>
  @endforelse
  @if ($modifiable && $o->ouverte())<a class="btn or" href="/devis/nouveau?opportunite={{ $o->id }}"><x-icone nom="plus" taille="18" trait="2.25" />Créer un devis</a>@endif
</div>
</div>
@endsection
