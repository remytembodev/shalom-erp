{{-- Rapport d'avancement d'un projet (version écran). ProjetController::rapport. --}}
@extends('layouts.app')
@section('titre', 'Rapport — '.$p->nom)
@section('contenu')
<div class="entete no-print"><div><h1>Rapport d'avancement</h1><p>Version destinée au client : aucun coût interne n'y figure.</p></div>
  <div class="actions"><a class="btn clair" href="/projets/{{ $p->id }}">Retour au projet</a><a class="btn" href="/projets/{{ $p->id }}/rapport/pdf" target="_blank">Télécharger le PDF</a></div></div>
<div class="papier">
  <div class="haut">@include('_entreprise')<div style="text-align:right"><h2>RAPPORT D'AVANCEMENT</h2>Au {{ jour(today()) }}<br><br><b>{{ $p->tiers?->nom }}</b></div></div>
  <h2>{{ $p->nom }}</h2>
  <dl><dt>Statut</dt><dd>{{ $p->statut }}</dd><dt>Chef de projet</dt><dd>{{ $p->chef?->name ?? '—' }}</dd><dt>Période</dt><dd>{{ jour($p->debut) }} → {{ jour($p->fin) }}</dd>
    <dt>Avancement</dt><dd><b>{{ $p->avancement() }} %</b> ({{ pluriel($p->taches->where('statut', 'Terminé')->count(), 'tâche(s) terminée(s) sur') }} {{ $p->taches->count() }})</dd></dl>
  <h3>Jalons</h3>
  <table><tr><th>Jalon</th><th>Échéance</th><th>État</th></tr>
    @forelse ($p->jalons as $j)<tr><td>{{ $j->nom }}</td><td>{{ jour($j->echeance) }}</td><td>{{ $j->atteint ? 'Atteint' : 'À venir' }}</td></tr>@empty <tr><td colspan="3">Aucun jalon défini.</td></tr>@endforelse</table>
  <h3>Tâches</h3>
  <table><tr><th>Tâche</th><th>Phase</th><th>Échéance</th><th>État</th></tr>
    @forelse ($p->taches->sortBy('echeance') as $t)<tr><td>{{ $t->titre }}</td><td>{{ $t->phase?->nom }}</td><td>{{ jour($t->echeance) }}</td><td>{{ $t->statut }}{{ $t->enRetard() ? ' (en retard)' : '' }}</td></tr>@empty <tr><td colspan="4">Aucune tâche définie.</td></tr>@endforelse</table>
  @if ($interne)
  <h3>Facturation</h3>
  <dl><dt>Montant du contrat</dt><dd>{{ fmt($p->montant, $p->devise) }}</dd><dt>Facturé à ce jour</dt><dd>{{ fmt($fin['facture'], $p->devise) }}</dd><dt>Réglé à ce jour</dt><dd>{{ fmt($fin['encaisse'], $p->devise) }}</dd></dl>
  @endif
</div>
@endsection
