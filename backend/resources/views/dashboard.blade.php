{{-- Tableau de bord : indicateurs, alertes, relances, mes tâches, pipeline, projets prioritaires. Données de App\Support\TableauDeBord. --}}
@extends('layouts.app')
@section('contenu')
@php
  $u = auth()->user();
  $prenom = explode(' ', trim($u->name))[0];
  $finances = $u->peut('finances_projets');
  $maxEtape = $pipeline ? max(1, collect($pipeline['etapes'])->whereNotIn('etape', ['Gagné', 'Perdu'])->max('valeur_usd')) : 1;
  $teintes = ['Nouveau' => '#B9C4D4', 'Contacté' => '#8D9DB4', 'Besoin qualifié' => '#5F7393', 'Devis envoyé' => '#2E4669', 'Négociation' => '#0B1F3A'];
@endphp
<div class="entete">
  <div><p>{{ ucfirst(now()->translatedFormat('l j F Y')) }}</p><h1>Tableau de bord — Bonjour {{ $prenom }}</h1></div>
  <nav class="segments" aria-label="Période">
    @foreach (\App\Support\TableauDeBord::PERIODES as $cle => $libelle)
      <a href="/?periode={{ $cle }}" @if ($periode === $cle) aria-current="true" class="actif" @endif>{{ $libelle }}</a>
    @endforeach
  </nav>
</div>

{{-- Une seule alerte : un bandeau ; plusieurs : un seul bloc « Points d'attention » au lieu de bandeaux empilés --}}
@if (count($alertes) === 1)
  <div class="message alerte" role="status"><x-icone nom="alerte" taille="18" /><span>{{ $alertes[0] }}</span></div>
@elseif (count($alertes) > 1)
  <div class="message alerte a-traiter" role="status"><x-icone nom="alerte" taille="18" />
    <div><b>Points d'attention · {{ count($alertes) }}</b>
      <ul>@foreach ($alertes as $a)<li>{{ $a }}</li>@endforeach</ul>
    </div>
  </div>
@endif

@if ($tresorerie)
<section class="kpis" aria-label="Indicateurs de la période">
  @php
    $tend = function ($a, $b, $hausseBonne) {
      if ($b <= 0.005) return ['neutre', $a > 0 ? 'rien sur la période précédente' : 'aucun mouvement'];
      $pct = (int) round(100 * ($a - $b) / $b);
      if ($pct === 0) return ['neutre', '= stable vs période précédente'];
      return [($pct > 0) === $hausseBonne ? 'bon' : 'mauvais', ($pct > 0 ? '▲ ' : '▼ ').abs($pct).' % vs période précédente'];
    };
    [$cE, $tE] = $tend($tresorerie['entrees_mois'], $tresorerie['entrees_mois_prec'], true);
    [$cS, $tS] = $tend($tresorerie['sorties_mois'], $tresorerie['sorties_mois_prec'], false);
  @endphp
  <a class="kpi sombre" href="/tresorerie" style="text-decoration:none"><p class="etiquette">Trésorerie totale</p><div class="chiffre">{{ fmt($tresorerie['total_usd']) }} <small>USD</small></div><span class="tendance neutre">Tous comptes, au taux du jour</span></a>
  <div class="kpi"><p class="etiquette">Encaissé · {{ mb_strtolower($periode_libelle) }}</p><div class="chiffre">{{ fmt($tresorerie['entrees_mois']) }} <small>USD</small></div><span class="tendance {{ $cE }}" title="Période précédente : {{ fmt($tresorerie['entrees_mois_prec']) }} USD">{{ $tE }}</span></div>
  <div class="kpi"><p class="etiquette">Décaissé · {{ mb_strtolower($periode_libelle) }}</p><div class="chiffre">{{ fmt($tresorerie['sorties_mois']) }} <small>USD</small></div><span class="tendance {{ $cS }}" title="Période précédente : {{ fmt($tresorerie['sorties_mois_prec']) }} USD">{{ $tS }}</span></div>
  <a class="kpi" href="/tresorerie/echeancier" style="text-decoration:none;color:inherit"><p class="etiquette" title="Les factures en CDF sont converties au taux du jour">À recouvrer · équivalent au taux du jour</p><div class="chiffre">{{ fmt($tresorerie['a_recouvrer_usd']) }} <small>USD</small></div>
    <span class="tendance {{ $tresorerie['nb_en_retard'] ? 'mauvais' : 'neutre' }}">@if ($tresorerie['nb_en_retard']){{ pluriel($tresorerie['nb_en_retard'], 'facture(s) en retard') }} : {{ fmt($tresorerie['en_retard_usd']) }} USD @else Aucune facture en retard @endif</span></a>
</section>
@endif

<div class="deux">
  @if ($tresorerie)
  <section class="carte">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px"><h2>Soldes par compte</h2><a href="/tresorerie" style="font-weight:600;font-size:.9rem">Trésorerie</a></div>
    @if (! $tresorerie['comptes'])<p class="note">Aucun compte. <a href="/tresorerie">Créer les caisses et comptes</a>.</p>@else
    <div class="defile"><table>
      <thead><tr><th>Compte</th><th class="n">Solde</th></tr></thead>
      <tbody>
      @foreach ($tresorerie['comptes'] as $c)
      <tr><td><b style="font-weight:600">{{ $c['nom'] }}</b><div class="note">{{ $c['type'] }}@if ($c['alerte']) · <span class="badge alerte">Sous le seuil</span>@endif</div></td><td class="n" style="white-space:nowrap">{{ fmt($c['solde'], $c['devise']) }}@if ($c['devise'] !== 'USD')<div class="note">≈ {{ fmt($c['solde_usd']) }}</div>@endif</td></tr>
      @endforeach
      </tbody>
    </table></div>@endif
  </section>
  @endif

  <section class="carte">
    <h2>À traiter aujourd'hui</h2>
    @forelse ($relances as $x)
      <a href="/prospects/{{ $x['tiers_id'] }}" style="display:flex;gap:12px;align-items:flex-start;padding:10px 0;border-top:{{ $loop->first ? '0' : '1px solid var(--trait-fin)' }};text-decoration:none;color:inherit">
        <span style="width:8px;height:8px;margin-top:7px;border-radius:50%;flex-shrink:0;background:{{ $x['retard'] ? 'var(--danger)' : 'var(--or)' }}"></span>
        <span style="flex-grow:1;min-width:0"><b style="display:block;font-weight:600">{{ $x['tiers'] }}</b><span class="note">{{ $x['libelle'] }}</span></span>
        <span class="badge {{ $x['retard'] ? 'danger' : 'alerte' }}">{{ $x['retard'] ? 'En retard · '.substr(jour($x['echeance']), 0, 5) : "Aujourd'hui" }}</span>
      </a>
    @empty <p class="note">Aucune relance en attente.</p>
    @endforelse
    @if ($prospection && ($prospection['aujourdhui'] || $prospection['demain'] || $prospection['en_retard']))
      <h3 style="display:flex;justify-content:space-between;align-items:baseline;gap:8px">Ma prospection du jour <a class="lien-discret" href="/prospection" style="font-size:.85rem;font-weight:500">Voir le programme</a></h3>
      @foreach ($prospection['aujourdhui'] as $x)
        <a href="/prospection#j-{{ today()->toDateString() }}" style="display:flex;gap:12px;align-items:flex-start;padding:8px 0;text-decoration:none;color:inherit">
          <x-icone nom="calendrier" taille="18" style="margin-top:2px;color:var(--texte-2)" />
          <span style="flex-grow:1;min-width:0"><b style="display:block;font-weight:600">{{ $x['type'] }}{{ $x['cible'] ? ' · '.$x['cible'] : '' }}</b>@if ($x['objectif'])<span class="note">{{ $x['objectif'] }}</span>@endif</span>
          @if ($x['heure'])<span class="badge marque">{{ $x['heure'] }}</span>@endif
        </a>
      @endforeach
      <p class="note" style="margin:4px 0 0">{{ $prospection['aujourdhui'] ? '' : 'Rien de prévu aujourd\'hui. ' }}Demain : {{ $prospection['demain'] ? pluriel($prospection['demain'], 'action(s)') : 'rien de prévu' }}.@if ($prospection['en_retard']) <span class="badge danger">{{ pluriel($prospection['en_retard'], 'action(s) en retard') }}</span>@endif</p>
    @endif
    @if ($mes_interventions)
      <h3>Mes interventions</h3>
      @foreach ($mes_interventions as $x)
        <a href="/interventions/{{ $x['id'] }}" style="display:flex;gap:12px;align-items:flex-start;padding:8px 0;text-decoration:none;color:inherit">
          <x-icone nom="outil" taille="18" style="margin-top:2px;color:var(--texte-2)" />
          <span style="flex-grow:1;min-width:0"><b style="display:block;font-weight:600">{{ $x['client'] }}</b><span class="note">{{ $x['titre'] }}</span></span>
          <span class="badge {{ $x['retard'] || $x['urgente'] ? 'danger' : '' }}">{{ $x['urgente'] ? 'Urgent · ' : '' }}{{ $x['statut'] }}{{ $x['date_prevue'] ? ' · '.\Carbon\Carbon::parse($x['date_prevue'])->format('d/m H:i') : '' }}</span>
        </a>
      @endforeach
    @endif
    @if ($mes_taches)
      <h3>Mes tâches</h3>
      @foreach ($mes_taches as $t)
        <a href="/taches/{{ $t['id'] }}" style="display:flex;gap:12px;align-items:flex-start;padding:8px 0;text-decoration:none;color:inherit">
          <x-icone nom="mallette" taille="18" style="margin-top:2px;color:var(--texte-2)" />
          <span style="flex-grow:1;min-width:0"><b style="display:block;font-weight:600">{{ $t['titre'] }}</b><span class="note">{{ $t['projet'] }}</span></span>
          <span class="badge {{ $t['retard'] ? 'danger' : '' }}">{{ $t['statut'] }}{{ $t['echeance'] ? ' · '.jour($t['echeance']) : '' }}</span>
        </a>
      @endforeach
    @endif
  </section>

  @if ($pipeline)
  <section class="carte">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px"><h2>Pipeline commercial</h2><a href="/pipeline" style="font-weight:600;font-size:.9rem">Ouvrir</a></div>
    <div class="etapes">
      @foreach ($pipeline['etapes'] as $e)
        @continue(in_array($e['etape'], ['Gagné', 'Perdu']))
        <div class="etape"><span>{{ $e['etape'] }} <span class="note">· {{ $e['nombre'] }}</span></span><span class="piste"><span style="width:{{ round(100 * $e['valeur_usd'] / $maxEtape) }}%;background:{{ $teintes[$e['etape']] ?? '#0B1F3A' }}"></span></span><span class="num" style="text-align:right;font-variant-numeric:tabular-nums">{{ fmt($e['valeur_usd']) }} USD</span></div>
      @endforeach
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:28px;margin-top:16px;padding-top:14px;border-top:1px solid var(--trait-fin)">
      <div><div class="etiquette">Taux de conversion</div><div class="chiffre" style="font-size:1.15rem">{{ $pipeline['taux_conversion'] === null ? '—' : $pipeline['taux_conversion'].' %' }}</div></div>
      <div><div class="etiquette">Prévisionnel pondéré</div><div class="chiffre" style="font-size:1.15rem">{{ fmt($pipeline['previsionnel_usd']) }} USD</div></div>
      <div><div class="etiquette">Gagné · {{ mb_strtolower($periode_libelle) }}</div><div class="chiffre" style="font-size:1.15rem;color:var(--ok)">{{ fmt($pipeline['gagne_periode_usd']) }} USD</div></div>
    </div>
  </section>
  @endif

  @if ($maintenance)
  <section class="carte">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px"><h2>Maintenance</h2><a href="/maintenance" style="font-weight:600;font-size:.9rem">Interventions</a></div>
    <div style="display:flex;flex-wrap:wrap;gap:28px">
      <div><div class="etiquette">Ouvertes</div><div class="chiffre" style="font-size:1.15rem">{{ $maintenance['ouvertes'] }}</div></div>
      <div><div class="etiquette">En retard</div><div class="chiffre" style="font-size:1.15rem;{{ $maintenance['en_retard'] ? 'color:var(--danger)' : '' }}">{{ $maintenance['en_retard'] }}</div></div>
      <div><div class="etiquette">Délai promis dépassé</div><div class="chiffre" style="font-size:1.15rem;{{ $maintenance['delais_depasses'] ? 'color:var(--danger)' : '' }}">{{ $maintenance['delais_depasses'] }}</div></div>
    </div>
    @if ($maintenance['contrats_fin'])
      <h3>Contrats à renouveler</h3>
      @foreach ($maintenance['contrats_fin'] as $c)
        <a href="/maintenance/contrats/{{ $c['id'] }}" style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;text-decoration:none;color:inherit"><span><b style="font-weight:600">{{ $c['reference'] }}</b> · {{ $c['client'] }}</span>
          <span class="badge {{ $c['echu'] ? 'danger' : 'alerte' }}">{{ $c['echu'] ? 'Échu le' : 'Échéance le' }} {{ jour($c['date_fin']) }}</span></a>
      @endforeach
    @endif
    @if ($maintenance['a_facturer'])
      <h3>Contrats à facturer</h3>
      @foreach ($maintenance['a_facturer'] as $c)
        <a href="/maintenance/contrats/{{ $c['id'] }}" style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;text-decoration:none;color:inherit"><span><b style="font-weight:600">{{ $c['reference'] }}</b> · {{ $c['client'] }}</span>
          <span class="badge alerte">{{ pluriel($c['periodes'], 'période(s)') }}</span></a>
      @endforeach
    @endif
  </section>
  @endif

  @if ($projets !== null)
  <section class="carte">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px"><h2>Projets en cours</h2><a href="/projets" style="font-weight:600;font-size:.9rem">{{ ($nb_projets ?? 0) > count($projets) ? 'Voir les '.$nb_projets.' projets' : 'Tous les projets' }}</a></div>
    @forelse ($projets as $p)
      @php $pct = $finances && $p['budget'] > 0 ? round(100 * $p['depenses'] / $p['budget']) : null; @endphp
      <a href="/projets/{{ $p['id'] }}" style="display:flex;flex-direction:column;gap:8px;padding:14px;margin-bottom:10px;border:1px solid var(--trait);border-radius:10px;text-decoration:none;color:inherit">
        <span style="display:flex;justify-content:space-between;gap:12px;align-items:baseline"><b style="font-weight:600">{{ $p['nom'] }}</b>
          @if ($p['retards'])<span class="badge danger">{{ pluriel($p['retards'], 'tâche(s) en retard') }}</span>@else<span class="badge ok">Dans les temps</span>@endif</span>
        <span class="note">{{ $p['client'] }}{{ $p['fin'] ? ' · fin prévue le '.jour($p['fin']) : '' }}</span>
        <span style="display:grid;grid-template-columns:90px 1fr 44px;gap:10px;align-items:center;font-size:.8rem;color:var(--texte-2)"><span>Avancement</span><span class="barre-av"><span style="width:{{ $p['avancement'] }}%"></span></span><span style="text-align:right">{{ $p['avancement'] }} %</span></span>
        @if ($pct !== null)
        <span style="display:grid;grid-template-columns:90px 1fr 44px;gap:10px;align-items:center;font-size:.8rem;color:var(--texte-2)"><span>Budget</span><span class="barre-av {{ $p['alerte_budget'] === 'depasse' ? 'danger' : 'alerte' }}"><span style="width:{{ min($pct, 100) }}%"></span></span><span style="text-align:right">{{ $pct }} %</span></span>
        @endif
      </a>
    @empty <p class="note">Aucun projet en cours.</p>
    @endforelse
  </section>
  @endif
</div>
@endsection
