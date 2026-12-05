{{-- Bons de commande par statut et indicateurs des achats. AchatController::index. --}}
@extends('layouts.app')
@section('titre', 'Achats et fournisseurs')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Achats</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('achats', 'w'); @endphp
<div class="entete">
  <div><h1>Achats et fournisseurs</h1><p>Commandez, réceptionnez la marchandise (elle entre en stock), puis enregistrez la facture du fournisseur : elle devient une dette à payer dans l'échéancier.</p></div>
  @if ($ecrire)<div class="actions">
    <a class="btn clair" href="/achats/factures/nouvelle"><x-icone nom="facture" taille="17" />Facture fournisseur</a>
    <a class="btn or" href="/achats/commandes/nouvelle"><x-icone nom="plus" taille="17" trait="2.25" />Nouveau bon de commande</a>
  </div>@endif
</div>
@include('achats._onglets')

<div class="kpis">
  <a class="kpi sombre" href="/achats?vue={{ urlencode('À recevoir') }}" style="text-decoration:none"><p class="etiquette">Commandes à recevoir</p><div class="chiffre">{{ $chiffres['a_recevoir'] }}</div><span class="tendance neutre">en attente de livraison</span></a>
  <a class="kpi" href="/achats?vue={{ urlencode('En retard') }}" style="text-decoration:none;color:inherit"><p class="etiquette">Livraisons en retard</p><div class="chiffre">{{ $chiffres['en_retard'] }}</div><span class="tendance {{ $chiffres['en_retard'] ? 'mauvais' : 'neutre' }}">{{ $chiffres['en_retard'] ? 'date prévue dépassée : relancez le fournisseur' : 'aucun retard' }}</span></a>
  <a class="kpi" href="/achats/factures" style="text-decoration:none;color:inherit"><p class="etiquette">Factures fournisseur à payer</p>
    <div class="chiffre">@forelse ($chiffres['a_payer'] as $devise => $m){{ fmt($m) }} <small>{{ $devise }}</small>@if (! $loop->last)<br>@endif @empty 0 @endforelse</div>
    <span class="tendance {{ $chiffres['factures_retard'] ? 'mauvais' : 'neutre' }}">{{ $chiffres['factures_retard'] ? $chiffres['factures_retard'].' en retard de paiement' : 'aucun retard de paiement' }}</span></a>
</div>

<div class="carte liste">
  <nav class="vues" aria-label="Statut">
    @foreach ($vues as $v)<a href="/achats?vue={{ urlencode($v) }}" @if ($vue === $v) aria-current="page" @endif>{{ $v }}</a>@endforeach
  </nav>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>Numéro</th><th>Fournisseur</th><th>Date</th><th>Livraison prévue</th><th>Statut</th><th class="n">Total</th></tr></thead>
    <tbody>
    @forelse ($commandes as $c)
    <tr data-href="/achats/commandes/{{ $c->id }}">
      <td style="white-space:nowrap"><a href="/achats/commandes/{{ $c->id }}"><b>{{ $c->numero }}</b></a></td>
      <td><b style="font-weight:600">{{ $c->tiers->nom }}</b>@if ($c->projet)<div class="note">Projet : {{ $c->projet->nom }}</div>@endif</td>
      <td data-valeur="{{ $c->date->format('Ymd') }}">{{ jour($c->date) }}</td>
      <td data-valeur="{{ $c->livraison_prevue?->format('Ymd') }}">{{ $c->livraison_prevue ? jour($c->livraison_prevue) : '—' }}@if ($c->enRetard())<div><span class="badge danger">En retard</span></div>@endif</td>
      <td><span class="badge {{ $c->ton() }}">{{ $c->statut }}</span></td>
      <td class="n" data-valeur="{{ $c->total }}">{{ fmt($c->total, $c->devise) }}</td>
    </tr>
    @empty
    <tr data-fixe><td colspan="6"><x-vide icone="chariot" titre="{{ $vue === 'En retard' ? 'Aucune livraison en retard' : ($vue === 'À recevoir' ? 'Aucune livraison attendue' : 'Aucune commande') }}" texte="Un bon de commande liste ce que vous achetez à un fournisseur ; il peut contenir autant de lignes que nécessaire.">
      @if ($ecrire)<a class="btn clair petit" href="/achats/commandes/nouvelle">Créer un bon de commande</a>@endif
    </x-vide></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $commandes->firstItem() ?? 0 }} à {{ $commandes->lastItem() ?? 0 }} sur {{ $commandes->total() }}</span><div class="pagination">{{ $commandes->links('_pages') }}</div></div>
</div>
@endsection
