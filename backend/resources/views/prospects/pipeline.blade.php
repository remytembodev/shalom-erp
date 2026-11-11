@extends('layouts.app')
@section('titre', 'Pipeline commercial')
@section('contenu')
<div class="entete">
  <div><h1>Pipeline commercial</h1><p>Opportunités en cours, et gagnées ou perdues depuis 60 jours. Une opportunité se crée depuis la fiche du prospect.</p></div>
  <form class="ligne" method="get"><label>Commercial<select name="commercial"><option value="">Tous</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(request('commercial') == $c->id)>{{ $c->name }}</option>@endforeach</select></label><button class="btn clair">Filtrer</button></form>
</div>
<div class="kanban">
  @foreach ($colonnes as $etape => $opps)
  <div class="colonne">
    <h3><span>{{ $etape }}</span><span class="badge">{{ $opps->count() }}</span></h3>
    <div class="note" style="margin-bottom:8px">{{ fmt($opps->sum(fn ($o) => \App\Support\Erp::versUsd($o->montant, $o->devise)), 'USD') }}</div>
    @foreach ($opps as $o)
    <a class="fiche" href="/opportunites/{{ $o->id }}" style="display:block;color:inherit">
      <b>{{ $o->titre }}</b>{{ $o->tiers->nom }}<br>{{ fmt($o->montant, $o->devise) }} · {{ $o->probabilite }} %
      <div class="note">{{ $o->commercial?->name }}{{ $o->date_prevue ? ' · '.jour($o->date_prevue) : '' }}</div>
    </a>
    @endforeach
  </div>
  @endforeach
</div>
@endsection
