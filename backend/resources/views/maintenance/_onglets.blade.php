{{-- Onglets du module Maintenance et SAV (les contrats et le parc demandent le droit « maintenance »). --}}
@php $onglets = ['maintenance' => 'Interventions'] + (auth()->user()->peut('maintenance') ? ['maintenance/contrats' => 'Contrats', 'maintenance/equipements' => "Parc d'équipements"] : []); @endphp
@if (count($onglets) > 1)
<nav class="onglets no-print" aria-label="Sections de la maintenance">
  @foreach ($onglets as $chemin => $libelle)
    <a href="/{{ $chemin }}" @if (request()->is($chemin, $chemin.'/*') && ! ($chemin === 'maintenance' && request()->is('maintenance/*'))) aria-current="page" @endif>{{ $libelle }}</a>
  @endforeach
</nav>
@endif
