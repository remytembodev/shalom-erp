{{-- Onglets de la section Trésorerie. --}}
@php
  $onglets = [
    'tresorerie' => 'Comptes', 'tresorerie/operations' => 'Opérations', 'tresorerie/echeancier' => 'Échéancier',
    'tresorerie/clotures' => 'Clôtures de caisse', 'tresorerie/rapprochement' => 'Rapprochement',
    'tresorerie/previsionnel' => 'Prévisionnel', 'tresorerie/prevu-realise' => 'Prévu / réalisé', 'tresorerie/rapports' => 'Rapports',
  ];
@endphp
<nav class="onglets no-print" aria-label="Sections de la trésorerie">
  @foreach ($onglets as $chemin => $libelle)
    <a href="/{{ $chemin }}" @if (request()->is($chemin)) aria-current="page" @endif>{{ $libelle }}</a>
  @endforeach
</nav>
