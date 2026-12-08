{{-- Enregistrement d'une facture fournisseur, rapprochée du bon de commande s'il y en a un. AchatController::nouvelleFacture. --}}
@extends('layouts.app')
@section('titre', 'Facture fournisseur')
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><a href="/achats/factures">Factures fournisseur</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Nouvelle</span>@endsection
@section('contenu')
<div class="entete"><div><h1>Enregistrer une facture fournisseur</h1><p>Elle crée la dette à payer dans l'échéancier. Rattachée à une commande, elle est comparée à ce qui a été reçu : un écart doit être justifié.</p></div></div>
<form method="post" action="/achats/factures" class="carte" @if ($bc) data-attendu="{{ $attendu }}" data-devise="{{ $bc->devise }}" @endif>@csrf
  <div class="champs">
    <label>Fournisseur<x-choix-distant name="tiers_id" liste="fournisseurs" :valeur="old('tiers_id', $fournisseur?->id)" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : $fournisseur?->nom" placeholder="Tapez le nom du fournisseur" required /></label>
    <label>Bon de commande (facultatif)<select name="bon_commande_id"><option value="">— sans commande —</option>
      @foreach ($commandes as $c)<option value="{{ $c->id }}" @selected(old('bon_commande_id', $bc?->id) == $c->id)>{{ $c->numero }} · {{ $c->tiers->nom }} · {{ fmt($c->total, $c->devise) }}</option>@endforeach</select></label>
    <label>N° de la facture du fournisseur<input name="numero_fournisseur" value="{{ old('numero_fournisseur') }}" required></label>
    <label>Date de la facture<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" required></label>
    <label>À payer avant le<input type="date" name="echeance" value="{{ old('echeance', today()->addDays(30)->toDateString()) }}" required></label>
    <label>Montant total<input name="montant" value="{{ old('montant', $attendu ?: '') }}" inputmode="decimal" required placeholder="0,00"></label>
    <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $bc?->devise ?? 'USD') === $d)>{{ $d }}</option>@endforeach</select></label>
    <label>Objet (facultatif)<input name="libelle" value="{{ old('libelle') }}" placeholder="Ex. : transport, câbles"></label>
  </div>
  @if ($bc)<p class="note">Commande {{ $bc->numero }} : montant attendu {{ fmt($attendu, $bc->devise) }} (ce qui a été reçu, moins ce qui est déjà facturé).</p>@endif
  <p class="message alerte" data-ecart role="status" hidden></p>
  <label data-motif>Motif de l'écart <span class="note">(obligatoire si le montant diffère de l'attendu)</span><input name="motif_ecart" value="{{ old('motif_ecart') }}" placeholder="Ex. : frais de transport ajoutés, remise accordée"></label>
  <p><button class="btn">Enregistrer la facture</button> <a class="btn clair" href="{{ $bc ? '/achats/commandes/'.$bc->id : '/achats/factures' }}">Annuler</a></p>
</form>
@endsection
