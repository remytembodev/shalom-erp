{{-- Liens de pagination communs aux listes. --}}
@if ($paginator->hasPages())
<nav>
  @if (! $paginator->onFirstPage())<a class="btn clair petit" href="{{ $paginator->previousPageUrl() }}">« Précédent</a>@endif
  <span class="note">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
  @if ($paginator->hasMorePages())<a class="btn clair petit" href="{{ $paginator->nextPageUrl() }}">Suivant »</a>@endif
</nav>
@endif
