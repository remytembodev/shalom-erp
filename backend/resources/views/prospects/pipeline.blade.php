{{-- Pipeline en colonnes (25 cartes par colonne), glisser-déposer pour changer d'étape. OpportuniteController::pipeline ($colonnes). --}}
@extends('layouts.app')
@section('titre', 'Pipeline commercial')
@section('contenu')
<div class="entete">
  <div><h1>Pipeline commercial</h1><p>Opportunités en cours, et gagnées ou perdues depuis 60 jours. Une opportunité se crée depuis la fiche du prospect.</p></div>
  <form class="ligne" method="get"><label class="etroit" style="flex-basis:220px">Commercial<select name="commercial"><option value="">Tous</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(request('commercial') == $c->id)>{{ $c->name }}</option>@endforeach</select></label><button class="btn clair">Filtrer</button></form>
</div>
<p class="note no-print" id="aide-glisser" style="margin:-8px 0 14px">Faites glisser une carte vers une autre colonne pour changer son étape. Au clavier, ouvrez la carte et changez l'étape depuis sa fiche.</p>
<div class="kanban" data-pipeline>
  @foreach ($colonnes as $etape => $opps)
  <div class="colonne" data-etape="{{ $etape }}">
    <h3><span>{{ $etape }} <span class="note" style="font-weight:600">{{ $opps->count() }}</span></span><span class="note" style="font-variant-numeric:tabular-nums">{{ fmt($opps->sum(fn ($o) => \App\Support\Erp::versUsd($o->montant, $o->devise))) }} USD</span></h3>
    @foreach ($opps->take(25) as $o)
    <a class="fiche" href="/opportunites/{{ $o->id }}" @if (auth()->user()->peut('prospects', 'w') && $o->tiers->modifiablePar(auth()->user()) && $etape !== 'Gagné') draggable="true" data-opportunite="{{ $o->id }}" data-titre="{{ $o->titre }}" @endif style="{{ $etape === 'Gagné' ? 'background:var(--ok-fond);border-color:var(--ok-bord)' : ($etape === 'Perdu' ? 'background:var(--fond)' : '') }}">
      <span class="note" style="display:block;font-size:.75rem">{{ $o->tiers->nom }}</span>
      <b>{{ $o->titre }}</b>
      <span style="display:flex;justify-content:space-between;align-items:baseline;margin:6px 0">
        <span style="font-family:var(--titres);font-weight:700;font-size:1rem;font-variant-numeric:tabular-nums">{{ fmt($o->montant, $o->devise) }}</span>
        <span class="note" style="font-weight:600">{{ $etape === 'Perdu' ? ($o->motif_perte ?? 'Perdu') : $o->probabilite.' %' }}</span>
      </span>
      <span style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding-top:8px;border-top:1px solid var(--trait-fin)">
        <span class="note" style="font-size:.75rem">{{ $o->commercial?->name ?? 'Non attribuée' }}</span>
        @if ($o->date_prevue)<span class="note" style="font-size:.75rem;display:inline-flex;gap:4px;align-items:center"><x-icone nom="horloge" taille="13" trait="2" />{{ jour($o->date_prevue) }}</span>@endif
      </span>
    </a>
    @endforeach
    @if ($opps->count() > 25)<p class="note" style="text-align:center;margin:6px 0">+ {{ $opps->count() - 25 }} autres · filtrez par commercial</p>@endif
  </div>
  @endforeach
</div>
<dialog id="dialogue-etape" class="dialogue" aria-labelledby="dialogue-etape-titre">
  <form method="dialog">
    <h2 id="dialogue-etape-titre"></h2>
    <p class="note" data-texte></p>
    <label data-motif hidden>Motif de la perte
      <select name="motif_perte">@foreach (\App\Models\Opportunite::MOTIFS as $m)<option>{{ $m }}</option>@endforeach</select>
    </label>
    <div class="actions" style="justify-content:flex-end;margin-top:18px">
      <button class="btn clair" value="annuler">Annuler</button>
      <button class="btn" value="confirmer" data-confirmer-etape>Confirmer</button>
    </div>
  </form>
</dialog>
@endsection
