@extends('layouts.app')
@section('titre', 'Pipeline commercial')
@section('contenu')
<div class="entete">
  <div><h1>Pipeline commercial</h1><p>Opportunités en cours, et gagnées ou perdues depuis 60 jours. Une opportunité se crée depuis la fiche du prospect.</p></div>
  <form class="ligne" method="get"><label class="etroit" style="flex-basis:220px">Commercial<select name="commercial"><option value="">Tous</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(request('commercial') == $c->id)>{{ $c->name }}</option>@endforeach</select></label><button class="btn clair">Filtrer</button></form>
</div>
<div class="kanban">
  @foreach ($colonnes as $etape => $opps)
  <div class="colonne">
    <h3><span>{{ $etape }} <span class="note" style="font-weight:600">{{ $opps->count() }}</span></span><span class="note" style="font-variant-numeric:tabular-nums">{{ fmt($opps->sum(fn ($o) => \App\Support\Erp::versUsd($o->montant, $o->devise))) }} $</span></h3>
    @foreach ($opps as $o)
    <a class="fiche" href="/opportunites/{{ $o->id }}" style="{{ $etape === 'Gagné' ? 'background:#F2FAF5;border-color:#CDEBD8' : ($etape === 'Perdu' ? 'background:#FAFBFC' : '') }}">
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
  </div>
  @endforeach
</div>
@endsection
