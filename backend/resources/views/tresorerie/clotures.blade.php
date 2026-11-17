{{-- Clôtures de caisse : comptage, écart, historique. TresorerieController::clotures. --}}
@extends('layouts.app')
@section('titre', 'Clôtures de caisse')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><a href="/tresorerie">Trésorerie</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Clôtures de caisse</span>@endsection
@section('contenu')
<div class="entete"><div><h1>Clôtures de caisse</h1><p>Comparez le solde compté au solde calculé.</p></div></div>
@include('tresorerie._onglets')
@if (auth()->user()->peut('tresorerie', 'w'))
<div class="carte">
  <form class="ligne" method="post" action="/tresorerie/clotures">@csrf
    <label>Caisse<select name="compte_id" required>@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(old('compte_id') == $c->id)>{{ $c->nom }} — solde calculé : {{ fmt($c->solde(), $c->devise) }}</option>@endforeach</select></label>
    <label class="etroit">Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" required></label>
    <label>Solde compté<input name="compte_reel" value="{{ old('compte_reel') }}" inputmode="decimal" required placeholder="0,00"></label>
    <label>Justification de l'écart<input name="justification" value="{{ old('justification') }}" placeholder="Ex. : pièce de 500 FC égarée"></label>
    <button class="btn">Clôturer</button>
  </form>
</div>
@endif
<div class="carte defile"><table>
  <tr><th>Date</th><th>Caisse</th><th class="n">Solde calculé</th><th class="n">Solde compté</th><th class="n">Écart</th><th>Justification</th><th>Par</th></tr>
  @forelse ($clotures as $c)
  <tr><td>{{ jour($c->date) }}</td><td>{{ $c->compte->nom }}</td><td class="n">{{ fmt($c->theorique, $c->compte->devise) }}</td><td class="n">{{ fmt($c->compte_reel) }}</td>
    <td class="n">@if (abs($c->ecart) > 0.005)<span class="badge danger">{{ fmt($c->ecart) }}</span>@else<span class="badge ok">0,00</span>@endif</td><td>{{ $c->justification }}</td><td>{{ $c->user?->name }}</td></tr>
  @empty <tr><td colspan="7" class="note">Aucune clôture enregistrée.</td></tr>
  @endforelse
</table></div>
@endsection
