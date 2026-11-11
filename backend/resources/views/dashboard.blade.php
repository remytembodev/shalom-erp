@extends('layouts.app')
@section('contenu')
<div class="entete"><div><h1>Tableau de bord</h1><p>{{ ucfirst(now()->translatedFormat('l j F Y')) }}</p></div></div>

@foreach ($alertes as $a)<div class="message alerte">{{ $a }}</div>@endforeach

@if ($tresorerie)
<div class="grille">
  <div class="carte"><div class="etiquette">Trésorerie totale</div><div class="chiffre">{{ fmt($tresorerie['total_usd']) }} <small>USD</small></div><div class="note">Tous comptes, au taux du jour</div></div>
  <div class="carte"><div class="etiquette">Encaissements du mois</div><div class="chiffre">{{ fmt($tresorerie['entrees_mois']) }} <small>USD</small></div><div class="note">Mois précédent : {{ fmt($tresorerie['entrees_mois_prec']) }}</div></div>
  <div class="carte"><div class="etiquette">Décaissements du mois</div><div class="chiffre">{{ fmt($tresorerie['sorties_mois']) }} <small>USD</small></div><div class="note">Mois précédent : {{ fmt($tresorerie['sorties_mois_prec']) }}</div></div>
  <div class="carte"><div class="etiquette">À recouvrer</div><div class="chiffre">{{ fmt($tresorerie['a_recouvrer_usd']) }} <small>USD</small></div>
    <div class="note">@if ($tresorerie['nb_en_retard'])<span class="badge danger">{{ $tresorerie['nb_en_retard'] }} facture(s) en retard : {{ fmt($tresorerie['en_retard_usd']) }} USD</span>@else Aucune facture en retard @endif</div></div>
</div>
<div class="carte">
  <h2>Soldes du jour par compte</h2>
  @if (! $tresorerie['comptes'])<p class="note">Aucun compte. <a href="/tresorerie">Créer les caisses et comptes</a>.</p>@else
  <div class="defile"><table>
    <tr><th>Compte</th><th>Type</th><th class="n">Solde</th><th class="n">Équivalent USD</th></tr>
    @foreach ($tresorerie['comptes'] as $c)
    <tr><td>{{ $c['nom'] }} @if ($c['alerte'])<span class="badge danger">Sous le seuil</span>@endif</td><td>{{ $c['type'] }}</td><td class="n">{{ fmt($c['solde'], $c['devise']) }}</td><td class="n">{{ fmt($c['solde_usd']) }}</td></tr>
    @endforeach
  </table></div>@endif
</div>
@endif

<div class="deux">
@if ($pipeline)
<div class="carte">
  <h2>Pipeline commercial</h2>
  <table>
    <tr><th>Étape</th><th class="n">Nombre</th><th class="n">Valeur (USD)</th></tr>
    @foreach ($pipeline['etapes'] as $e)<tr><td>{{ $e['etape'] }}</td><td class="n">{{ $e['nombre'] }}</td><td class="n">{{ fmt($e['valeur_usd']) }}</td></tr>@endforeach
  </table>
  <p class="note">Taux de conversion : <b>{{ $pipeline['taux_conversion'] === null ? '—' : $pipeline['taux_conversion'].' %' }}</b> · Chiffre d'affaires prévisionnel pondéré : <b>{{ fmt($pipeline['previsionnel_usd'], 'USD') }}</b></p>
</div>
@endif

<div class="carte">
  <h2>Relances à faire</h2>
  @forelse ($relances as $x)
    <p style="margin:0 0 8px"><a href="/prospects/{{ $x['tiers_id'] }}"><b>{{ $x['tiers'] }}</b></a> — {{ $x['libelle'] }}<br>
    <span class="badge {{ $x['retard'] ? 'danger' : 'alerte' }}">{{ $x['retard'] ? 'En retard depuis le' : "Aujourd'hui" }} {{ $x['retard'] ? jour($x['echeance']) : '' }}</span></p>
  @empty <p class="note">Aucune relance en attente.</p>
  @endforelse
</div>

@if ($projets !== null)
<div class="carte">
  <h2>Projets en cours</h2>
  @if (! $projets)<p class="note">Aucun projet en cours.</p>@else
  <div class="defile"><table>
    <tr><th>Projet</th><th>Avancement</th><th>Retards</th>@if (auth()->user()->role !== 'commercial')<th>Budget consommé</th>@endif</tr>
    @foreach ($projets as $p)
    @php $pct = $p['budget'] > 0 ? round(100 * $p['depenses'] / $p['budget']) : null; @endphp
    <tr><td><a href="/projets/{{ $p['id'] }}">{{ $p['nom'] }}</a><div class="note">{{ $p['client'] }}</div></td>
      <td><div class="barre-av"><span style="width:{{ $p['avancement'] }}%"></span></div><span class="note">{{ $p['avancement'] }} %</span></td>
      <td>@if ($p['retards'])<span class="badge danger">{{ $p['retards'] }} tâche(s)</span>@else <span class="badge ok">Aucun</span>@endif</td>
      @if (auth()->user()->role !== 'commercial')<td>@if ($pct === null)<span class="note">Pas de budget</span>@else<div class="barre-av {{ $p['alerte_budget'] === 'depasse' ? 'danger' : ($p['alerte_budget'] ? 'alerte' : '') }}"><span style="width:{{ min($pct, 100) }}%"></span></div><span class="note">{{ $pct }} %</span>@endif</td>@endif</tr>
    @endforeach
  </table></div>@endif
</div>
@endif

<div class="carte">
  <h2>Mes tâches</h2>
  @forelse ($mes_taches as $t)
    <p style="margin:0 0 8px"><a href="/projets/{{ $t['projet_id'] }}"><b>{{ $t['titre'] }}</b></a> — {{ $t['projet'] }}<br>
    <span class="badge {{ $t['retard'] ? 'danger' : '' }}">{{ $t['statut'] }}{{ $t['echeance'] ? ' · échéance '.jour($t['echeance']) : '' }}</span></p>
  @empty <p class="note">Aucune tâche ne vous est attribuée.</p>
  @endforelse
</div>
</div>
@endsection
