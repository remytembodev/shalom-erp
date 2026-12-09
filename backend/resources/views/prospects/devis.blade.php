{{-- Fiche d'un devis : lignes, totaux, PDF, envoi par e-mail. DevisController::show ($d). --}}
@extends('layouts.app')
@section('titre', 'Devis '.$d->numero)
@section('contenu')
<div class="entete no-print">
  <div><h1>Devis {{ $d->numero }} <span class="badge {{ $d->statut === 'Accepté' ? 'ok' : ($d->statut === 'Refusé' ? 'danger' : '') }}">{{ $d->statut }}</span>@if ($d->expire()) <span class="badge danger">Expiré</span>@endif</h1>
    @if ($d->opportunite)<p><a href="/opportunites/{{ $d->opportunite_id }}">{{ $d->opportunite->titre }}</a></p>@endif</div>
  <div class="actions">
    @if ($modifiable)
    <form class="ligne" method="post" action="/devis/{{ $d->id }}/statut">@csrf
      <select name="statut" style="width:auto" aria-label="Statut du devis">@foreach (\App\Models\Devis::STATUTS as $s)<option @selected($d->statut === $s)>{{ $s }}</option>@endforeach</select><button class="btn clair">Changer le statut</button>
    </form>
    @endif
    @if (auth()->user()->peut('tresorerie', 'w') && $d->statut === 'Accepté')<a class="btn clair" href="/factures/nouvelle?devis={{ $d->id }}">Facturer</a>@endif
    <a class="btn" href="/devis/{{ $d->id }}/pdf" target="_blank">Télécharger le PDF</a>
  </div>
</div>
@if ($d->expire())
<div class="message alerte no-print" role="status"><x-icone nom="alerte" taille="18" /><div>Ce devis n'est plus valable depuis le {{ jour($d->valide_jusqu) }}. Vérifiez que les prix tiennent toujours avant de prolonger sa validité.</div></div>
@endif
@if ($modifiable && in_array($d->statut, ['Brouillon', 'Envoyé'], true))
<div class="carte no-print"><form class="ligne" method="post" action="/devis/{{ $d->id }}/validite">@csrf
  <label class="etroit">Valable jusqu'au<input type="date" name="valide_jusqu" value="{{ old('valide_jusqu', $d->valide_jusqu?->toDateString()) }}" min="{{ today()->toDateString() }}" required></label>
  <button class="btn clair">{{ $d->expire() ? 'Prolonger la validité' : 'Modifier la validité' }}</button>
</form></div>
@endif
@if ($modifiable)
<div class="carte no-print"><details><summary>Envoyer le devis au client par e-mail</summary>
  <form method="post" action="/devis/{{ $d->id }}/envoyer">@csrf
    <div class="champs"><label>Adresse e-mail du client<input type="email" name="email" value="{{ $d->tiers->email }}" required placeholder="client@exemple.cd"></label>
    <label class="large">Message (facultatif, un texte standard est utilisé sinon)<textarea name="message" rows="3"></textarea></label></div>
    <p><button class="btn">Envoyer avec le PDF</button></p></form></details></div>
@endif
<div class="papier">
  <div class="haut">@include('_entreprise')
    <div style="text-align:right"><h2>DEVIS {{ $d->numero }}</h2>Date : {{ jour($d->date) }}<br>@if ($d->valide_jusqu)Valable jusqu'au {{ jour($d->valide_jusqu) }}<br>@endif<br><b>{{ $d->tiers->nom }}</b><br>{{ $d->tiers->contact }}<br>{{ $d->tiers->adresse }}<br>{{ $d->tiers->telephone }}</div></div>
  <table>
    <tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr>
    @foreach ($d->lignes as $l)<tr><td>{{ $l->designation }}</td><td class="n">{{ fmt($l->quantite) }}</td><td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->quantite * $l->prix) }}</td></tr>@endforeach
    @php $st = $d->sousTotal(); $apres = round($st * (1 - $d->remise_pct / 100), 2); @endphp
    <tfoot>
      <tr><td colspan="3" class="n">Sous-total</td><td class="n">{{ fmt($st, $d->devise) }}</td></tr>
      @if ($d->remise_pct > 0)<tr><td colspan="3" class="n">Remise {{ fmt($d->remise_pct) }} %</td><td class="n">− {{ fmt($st - $apres, $d->devise) }}</td></tr>@endif
      @if ($d->taxe_pct > 0)<tr><td colspan="3" class="n">Taxe {{ fmt($d->taxe_pct) }} %</td><td class="n">{{ fmt($d->total - $apres, $d->devise) }}</td></tr>@endif
      <tr><td colspan="3" class="n">Total</td><td class="n">{{ fmt($d->total, $d->devise) }}</td></tr>
    </tfoot>
  </table>
  <p class="note" style="margin-top:24px;white-space:pre-line">{{ \App\Support\Erp::param('mentions') }}</p>
</div>
@endsection
