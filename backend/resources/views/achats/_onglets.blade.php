{{-- Onglets du module Achats et fournisseurs. --}}
<nav class="onglets no-print" aria-label="Sections des achats">
  @foreach (['achats' => 'Bons de commande', 'achats/factures' => 'Factures fournisseur', 'achats/fournisseurs' => 'Fournisseurs'] as $chemin => $libelle)
    <a href="/{{ $chemin }}" @if (request()->is($chemin, $chemin.'/*') && ! ($chemin === 'achats' && request()->is('achats/factures*', 'achats/fournisseurs*'))) aria-current="page" @endif>{{ $libelle }}</a>
  @endforeach
</nav>
