{{-- Prévisionnel de trésorerie sur les prochains mois. TresorerieController::previsionnel ($mois). --}}
@extends('layouts.app')
@section('titre', 'Prévisionnel de trésorerie')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Prévisionnel</span>@endsection
@section('contenu')
<div class="entete"><div><h1>Prévisionnel de trésorerie</h1><p>Trois mois glissants, en USD au taux du jour</p></div><button class="btn clair" data-imprimer>Imprimer / PDF</button></div>
@include('tresorerie._onglets')
<div class="carte defile"><table>
  <tr><th></th>@foreach ($mois as $m)<th class="n">{{ $m['libelle'] }}</th>@endforeach</tr>
  <tr><td><b>Solde en début de mois</b></td>@foreach ($mois as $m)<td class="n"><b>{{ fmt($m['ouverture']) }}</b></td>@endforeach</tr>
  <tr><td>+ Factures clients à encaisser</td>@foreach ($mois as $m)<td class="n">{{ fmt($m['encaissements']) }}</td>@endforeach</tr>
  <tr><td>− Dettes fournisseurs à payer</td>@foreach ($mois as $m)<td class="n">{{ fmt($m['fournisseurs']) }}</td>@endforeach</tr>
  <tr><td>− Charges récurrentes</td>@foreach ($mois as $m)<td class="n">{{ fmt($m['charges']) }}</td>@endforeach</tr>
  <tr><td>− Dépenses approuvées non décaissées</td>@foreach ($mois as $m)<td class="n">{{ fmt($m['demandes']) }}</td>@endforeach</tr>
  <tfoot><tr><td>Solde prévu en fin de mois</td>@foreach ($mois as $m)<td class="n">@if ($m['cloture'] < 0)<span class="badge danger">{{ fmt($m['cloture']) }}</span>@else{{ fmt($m['cloture']) }}@endif</td>@endforeach</tr></tfoot>
</table>
<table style="margin-top:14px"><tr><td class="note">Pour information — ventes probables du pipeline (montant × probabilité), non comptées dans le solde</td>@foreach ($mois as $m)<td class="n note">{{ fmt($m['pipeline']) }}</td>@endforeach</tr></table>
<p class="note">Les factures et dettes déjà échues sont attendues sur le premier mois.</p></div>
<div class="carte no-print">
  <h2>Charges récurrentes mensuelles</h2>
  <table>@forelse ($charges as $c)<tr><td>{{ $c->libelle }}</td><td class="n">{{ fmt($c->montant, $c->devise) }}</td>
    <td>@if (auth()->user()->peut('tresorerie', 'w'))<form method="post" action="/tresorerie/charges/{{ $c->id }}/retirer">@csrf<button class="btn danger petit">Retirer</button></form>@endif</td></tr>
    @empty <tr><td class="note">Aucune charge récurrente (loyer, salaires, abonnements…).</td></tr>@endforelse</table>
  @if (auth()->user()->peut('tresorerie', 'w'))
  <form class="ligne" method="post" action="/tresorerie/charges" style="margin-top:12px">@csrf
    <label>Libellé<input name="libelle" placeholder="Loyer du bureau" required></label><label>Montant mensuel<input name="montant" inputmode="decimal" required placeholder="0,00"></label>
    <label class="etroit">Devise<select name="devise"><option>USD</option><option>CDF</option></select></label><button class="btn clair">Ajouter</button>
  </form>
  @endif
</div>
@endsection
