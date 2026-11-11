@extends('layouts.app')
@section('titre', 'Rapports commerciaux')
@section('contenu')
<div class="entete">
  <div><h1>Rapports commerciaux</h1><p>Opportunités créées sur la période, montants en USD au taux du jour</p></div>
  <form class="ligne" method="get"><label class="etroit">Du<input type="date" name="du" value="{{ $du }}"></label><label class="etroit">Au<input type="date" name="au" value="{{ $au }}"></label><button class="btn clair">Afficher</button></form>
</div>
<div class="grille">
  <div class="carte"><div class="etiquette">Opportunités</div><div class="chiffre">{{ $total['nombre'] }}</div></div>
  <div class="carte"><div class="etiquette">Taux de conversion</div><div class="chiffre">{{ $total['taux'] === null ? '—' : $total['taux'].' %' }}</div><div class="note">{{ $total['gagnees'] }} gagnée(s), {{ $total['perdues'] }} perdue(s)</div></div>
  <div class="carte"><div class="etiquette">Chiffre d'affaires gagné</div><div class="chiffre">{{ fmt($total['ca']) }} <small>USD</small></div></div>
  <div class="carte"><div class="etiquette">Prévisionnel pondéré</div><div class="chiffre">{{ fmt($previsionnel) }} <small>USD</small></div></div>
</div>
<div class="deux">
  <div class="carte"><h2>Par étape</h2><table><tr><th>Étape</th><th class="n">Nombre</th><th class="n">Valeur</th></tr>
    @foreach ($etapes as $e)<tr><td>{{ $e['etape'] }}</td><td class="n">{{ $e['nombre'] }}</td><td class="n">{{ fmt($e['valeur']) }}</td></tr>@endforeach</table></div>
  @foreach (['Par commercial' => $parCommercial, 'Par origine du contact' => $parOrigine] as $titre => $lignes)
  <div class="carte"><h2>{{ $titre }}</h2><table><tr><th></th><th class="n">Opportunités</th><th class="n">Gagnées</th><th class="n">Conversion</th><th class="n">CA gagné</th></tr>
    @forelse ($lignes as $l)<tr><td>{{ $l['cle'] }}</td><td class="n">{{ $l['nombre'] }}</td><td class="n">{{ $l['gagnees'] }}</td><td class="n">{{ $l['taux'] === null ? '—' : $l['taux'].' %' }}</td><td class="n">{{ fmt($l['ca']) }}</td></tr>
    @empty <tr><td colspan="5" class="note">Aucune donnée.</td></tr>@endforelse</table></div>
  @endforeach
  <div class="carte"><h2>Motifs de perte</h2><table>
    @forelse ($motifs as $m => $n)<tr><td>{{ $m }}</td><td class="n">{{ $n }}</td></tr>@empty <tr><td class="note">Aucune opportunité perdue sur la période.</td></tr>@endforelse</table></div>
</div>
@endsection
