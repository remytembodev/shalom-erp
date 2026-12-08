{{-- PDF du rapport d'avancement d'un projet ; coûts internes seulement si $interne. PdfController::rapport. --}}
@extends('pdf._base')
@section('cartouche')<h2>RAPPORT D'AVANCEMENT</h2>Au {{ today()->format('d/m/Y') }} @if ($p->tiers)@include('pdf._client', ['t' => $p->tiers])@endif @endsection
@section('corps')
<h3 style="font-size:14px;color:#1c2a27">{{ $p->nom }}</h3>
<dl>
  <dt>Statut</dt><dd>{{ $p->statut }}</dd>
  <dt>Chef de projet</dt><dd>{{ $p->chef?->name ?? '—' }}</dd>
  <dt>Période</dt><dd>{{ $p->debut?->format('d/m/Y') ?? '—' }} → {{ $p->fin?->format('d/m/Y') ?? '—' }}</dd>
  <dt>Avancement</dt><dd><b>{{ $p->avancement() }} %</b> ({{ pluriel($p->taches->where('statut', 'Terminé')->count(), 'tâche(s) terminée(s) sur') }} {{ $p->taches->count() }})</dd>
</dl>
<h3>Jalons</h3>
<table class="lignes"><tr><th>Jalon</th><th>Échéance</th><th>État</th></tr>
  @forelse ($p->jalons as $j)<tr><td>{{ $j->nom }}</td><td>{{ $j->echeance?->format('d/m/Y') ?? '—' }}</td><td>{{ $j->atteint ? 'Atteint' : 'À venir' }}</td></tr>@empty<tr><td colspan="3">Aucun jalon défini.</td></tr>@endforelse</table>
<h3>Tâches</h3>
<table class="lignes"><tr><th>Tâche</th><th>Phase</th><th>Échéance</th><th>État</th></tr>
  @forelse ($p->taches->sortBy('echeance') as $t)<tr><td>{{ $t->titre }}</td><td>{{ $t->phase?->nom }}</td><td>{{ $t->echeance?->format('d/m/Y') ?? '—' }}</td><td>{{ $t->statut }}{{ $t->enRetard() ? ' (en retard)' : '' }}</td></tr>@empty<tr><td colspan="4">Aucune tâche définie.</td></tr>@endforelse</table>
@if ($interne)
<h3>Facturation</h3>
<dl><dt>Montant du contrat</dt><dd>{{ fmt($p->montant, $p->devise) }}</dd><dt>Facturé à ce jour</dt><dd>{{ fmt($fin['facture'], $p->devise) }}</dd><dt>Réglé à ce jour</dt><dd>{{ fmt($fin['encaisse'], $p->devise) }}</dd></dl>
@endif
@endsection
