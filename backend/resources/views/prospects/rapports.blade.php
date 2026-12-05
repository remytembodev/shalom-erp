{{-- Rapports commerciaux d'une période, limités au périmètre de l'utilisateur. ProspectController::rapports. --}}
@extends('layouts.app')
@section('titre', 'Rapports commerciaux')
@section('fil')<span>Commercial</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Rapports commerciaux</span>@endsection
@section('contenu')
@php
  $ouvertes = collect($etapes)->whereNotIn('etape', ['Gagné', 'Perdu']);
  $maxEtape = max(1, $ouvertes->max('valeur'));
  $teintes = ['Nouveau' => '#B9C4D4', 'Contacté' => '#8D9DB4', 'Besoin qualifié' => '#5F7393', 'Devis envoyé' => '#2E4669', 'Négociation' => '#0B1F3A'];
  $gagne = collect($etapes)->firstWhere('etape', 'Gagné');
  $perdu = collect($etapes)->firstWhere('etape', 'Perdu');
  $maxMotif = max(1, $motifs->max() ?? 1);
@endphp
<div class="entete">
  <div><h1>Rapports commerciaux</h1><p>Opportunités créées du {{ jour($du) }} au {{ jour($au) }} · montants en USD au taux du jour</p></div>
  <form class="periode-rapport" method="get">
    <label>Du<input type="date" name="du" value="{{ $du }}"></label>
    <label>Au<input type="date" name="au" value="{{ $au }}"></label>
    <button class="btn clair">Afficher</button>
  </form>
</div>

<div class="kpis">
  <div class="kpi"><p class="etiquette">Opportunités</p><div class="chiffre">{{ $total['nombre'] }}</div><span class="tendance neutre">créées sur la période</span></div>
  <div class="kpi"><p class="etiquette">Taux de conversion</p><div class="chiffre">{{ $total['taux'] === null ? '—' : $total['taux'].' %' }}</div><span class="tendance neutre">{{ pluriel($total['gagnees'], 'gagnée(s),') }} {{ pluriel($total['perdues'], 'perdue(s)') }}</span></div>
  <div class="kpi sombre"><p class="etiquette">Chiffre d'affaires gagné</p><div class="chiffre">{{ fmt($total['ca']) }} <small>USD</small></div><span class="tendance neutre">opportunités gagnées</span></div>
  <div class="kpi"><p class="etiquette">Prévisionnel pondéré</p><div class="chiffre">{{ fmt($previsionnel) }} <small>USD</small></div><span class="tendance neutre">montant × probabilité</span></div>
</div>

<div class="deux">
  <section class="carte">
    <h2>Pipeline par étape</h2>
    <div class="etapes">
      @foreach ($ouvertes as $e)
        <div class="etape">
          <span>{{ $e['etape'] }} <span class="note">· {{ $e['nombre'] }}</span></span>
          <span class="piste" role="img" aria-label="{{ $e['etape'] }} : {{ fmt($e['valeur']) }} USD"><span style="width: {{ round(100 * $e['valeur'] / $maxEtape) }}%; background: {{ $teintes[$e['etape']] ?? '#0B1F3A' }}"></span></span>
          <span class="n">{{ fmt($e['valeur']) }} USD</span>
        </div>
      @endforeach
    </div>
    <div class="bilan-etapes">
      <span><span class="badge ok">Gagné</span> {{ $gagne['nombre'] }} · <b>{{ fmt($gagne['valeur']) }} USD</b></span>
      <span><span class="badge danger">Perdu</span> {{ $perdu['nombre'] }} · <b>{{ fmt($perdu['valeur']) }} USD</b></span>
    </div>
  </section>
  <section class="carte">
    <h2>Motifs de perte</h2>
    @if ($motifs->isEmpty())
      <x-vide icone="graphique" titre="Aucune opportunité perdue" texte="Rien n'a été perdu sur la période choisie." />
    @else
      <div class="etapes">
        @foreach ($motifs as $m => $n)
          <div class="etape">
            <span>{{ $m ?: 'Non précisé' }}</span>
            <span class="piste" role="img" aria-label="{{ $m ?: 'Non précisé' }} : {{ $n }}"><span style="width: {{ round(100 * $n / $maxMotif) }}%; background: #B42318"></span></span>
            <span class="n">{{ $n }}</span>
          </div>
        @endforeach
      </div>
    @endif
  </section>
</div>

@foreach (['Par commercial' => [$parCommercial, 'Commercial'], 'Par origine du contact' => [$parOrigine, 'Origine']] as $titre => [$lignes, $colonne])
<section class="carte liste">
  <div class="outils"><h2 style="margin:0">{{ $titre }}</h2></div>
  <div class="defile">
    <table data-triable>
      <thead><tr><th>{{ $colonne }}</th><th class="n">Opportunités</th><th class="n">Gagnées</th><th class="n">Conversion</th><th class="n">CA gagné (USD)</th></tr></thead>
      <tbody>
      @forelse ($lignes as $l)
        <tr><td><b style="font-weight:600">{{ $l['cle'] }}</b></td><td class="n">{{ $l['nombre'] }}</td><td class="n">{{ $l['gagnees'] }}</td>
          <td class="n" data-valeur="{{ $l['taux'] ?? -1 }}">{{ $l['taux'] === null ? '—' : $l['taux'].' %' }}</td><td class="n">{{ fmt($l['ca']) }}</td></tr>
      @empty
        <tr data-fixe><td colspan="5"><x-vide icone="graphique" titre="Aucune donnée sur la période" /></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>
@endforeach
@endsection
