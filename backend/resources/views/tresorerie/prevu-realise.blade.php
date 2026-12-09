{{-- Prévu / réalisé par catégorie pour un mois. TresorerieController. --}}
@extends('layouts.app')
@section('titre', 'Prévu / réalisé')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Prévu / réalisé</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('tresorerie', 'w'); @endphp
<div class="entete">
  <div><h1>Prévu / réalisé — {{ ucfirst($debut->translatedFormat('F Y')) }}</h1><p>Par catégorie, en USD. Le réalisé vient des opérations de trésorerie du mois.</p></div>
  <div class="actions no-print">
    <a class="btn clair" href="/tresorerie/prevu-realise?mois={{ $debut->copy()->subMonth()->format('Y-m') }}">« Mois précédent</a>
    <a class="btn clair" href="/tresorerie/prevu-realise?mois={{ $debut->copy()->addMonth()->format('Y-m') }}">Mois suivant »</a>
    <button class="btn clair" data-imprimer>Imprimer / PDF</button>
  </div>
</div>
@include('tresorerie._onglets')
<form method="post" action="/tresorerie/prevu-realise">@csrf<input type="hidden" name="mois" value="{{ $mois }}">
@foreach (['Recettes' => $recettes, 'Dépenses' => $depenses] as $titre => $lignes)
<div class="carte defile"><h2>{{ $titre }}</h2>
  <table><tr><th>Catégorie</th><th class="n" style="width:170px">Prévu</th><th class="n">Réalisé</th><th class="n">Écart</th><th style="width:22%">Réalisé / prévu</th></tr>
  @foreach ($lignes as $l)
  @php $ecart = $l['reel'] - $l['prevu']; $mauvais = $titre === 'Dépenses' ? $ecart > 0.005 : $ecart < -0.005; $pct = $l['prevu'] > 0 ? round(100 * $l['reel'] / $l['prevu']) : null; @endphp
  <tr><td>{{ $l['categorie']->nom }}</td>
    <td class="n">@if ($ecrire)<input name="prevu[{{ $l['categorie']->id }}]" aria-label="Prévu pour {{ $l['categorie']->nom }}" value="{{ $l['prevu'] > 0 ? $l['prevu'] : '' }}" inputmode="decimal" style="text-align:right" class="no-print"><span class="print-seul">{{ fmt($l['prevu']) }}</span>@else{{ fmt($l['prevu']) }}@endif</td>
    <td class="n">{{ fmt($l['reel']) }}</td>
    <td class="n">@if ($l['prevu'] > 0 || $l['reel'] > 0)<span class="badge {{ $mauvais ? 'danger' : 'ok' }}">{{ $ecart > 0 ? '+' : '' }}{{ fmt($ecart) }}</span>@endif</td>
    <td>@if ($pct !== null)<div class="barre-av {{ $titre === 'Dépenses' && $pct > 100 ? 'danger' : '' }}"><span style="width:{{ min($pct, 100) }}%"></span></div><span class="note">{{ $pct }} %</span>@endif</td></tr>
  @endforeach
  <tfoot><tr><td>Total</td><td class="n">{{ fmt($lignes->sum('prevu')) }}</td><td class="n">{{ fmt($lignes->sum('reel')) }}</td><td class="n">{{ fmt($lignes->sum('reel') - $lignes->sum('prevu')) }}</td><td></td></tr></tfoot>
  </table>
</div>
@endforeach
<div class="carte"><b>Résultat du mois</b> — prévu : {{ fmt($recettes->sum('prevu') - $depenses->sum('prevu'), 'USD') }} · réalisé : {{ fmt($recettes->sum('reel') - $depenses->sum('reel'), 'USD') }}
  @if ($ecrire)<p class="no-print"><label style="font-weight:400"><input type="checkbox" name="reconduire" value="1">Reprendre aussi ces prévisions pour le mois suivant (sans écraser celles déjà saisies)</label></p>
  <p class="no-print"><button class="btn">Enregistrer les prévisions</button></p>@endif</div>
</form>
@endsection
