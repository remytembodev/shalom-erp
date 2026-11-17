{{-- Onglets de la section Stock (Articles / Mouvements). --}}
<nav class="onglets no-print" aria-label="Sections du stock">
  <a href="/stock" @if (request()->is('stock')) aria-current="page" @endif>Articles</a>
  <a href="/stock/mouvements" @if (request()->is('stock/mouvements')) aria-current="page" @endif>Mouvements</a>
</nav>
