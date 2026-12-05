{{-- PDF d'un bon de commande à envoyer au fournisseur. AchatController::pdf ($bc). --}}
@extends('pdf._base')
@section('cartouche')<h2>BON DE COMMANDE</h2>N° <b>{{ $bc->numero }}</b><br>Date : {{ $bc->date->format('d/m/Y') }}@if ($bc->livraison_prevue)<br>Livraison souhaitée : {{ $bc->livraison_prevue->format('d/m/Y') }}@endif @include('pdf._client', ['t' => $bc->tiers])@endsection
@section('corps')
@if ($bc->statut === 'Annulé')<div class="annule">COMMANDE ANNULÉE</div>@endif
@if ($bc->projet)<p style="margin-top:16px">Projet : <b>{{ $bc->projet->nom }}</b></p>@endif
<table class="lignes">
  <tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr>
  @foreach ($bc->lignes as $l)<tr><td>{{ $l->designation }}</td><td class="n">{{ \App\Support\Stock::qte($l->quantite) }}</td><td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->montant()) }}</td></tr>@endforeach
</table>
<table class="totaux"><tr class="fort"><td>Total</td><td class="n">{{ fmt($bc->total, $bc->devise) }}</td></tr></table>
@if ($bc->notes)<p style="margin-top:18px;white-space:pre-line">{{ $bc->notes }}</p>@endif
@endsection
