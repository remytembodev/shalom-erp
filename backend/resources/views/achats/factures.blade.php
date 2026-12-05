{{-- Factures fournisseur : à payer, payées, annulées. AchatController::factures. --}}
@extends('layouts.app')
@section('titre', 'Factures fournisseur')
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Factures fournisseur</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('achats', 'w'); @endphp
<div class="entete">
  <div><h1>Factures fournisseur</h1><p>Chaque facture enregistrée devient une dette dans l'échéancier de la trésorerie ; le paiement s'y fait depuis un compte.</p></div>
  @if ($ecrire)<div class="actions"><a class="btn or" href="/achats/factures/nouvelle"><x-icone nom="plus" taille="17" trait="2.25" />Enregistrer une facture</a></div>@endif
</div>
@include('achats._onglets')
<div class="carte liste">
  <nav class="vues" aria-label="État">
    @foreach (['À payer', 'Payées', 'Annulées', 'Toutes'] as $v)<a href="/achats/factures?vue={{ urlencode($v) }}" @if ($vue === $v) aria-current="page" @endif>{{ $v }}</a>@endforeach
  </nav>
  <div class="defile">
  <table data-triable>
    <thead><tr><th>N° fournisseur</th><th>Fournisseur</th><th>Commande</th><th>Date</th><th>Échéance</th><th>État</th><th class="n">Montant</th>@if ($ecrire)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($factures as $f)
    <tr>
      <td><b>{{ $f->numero_fournisseur }}</b>@if ($f->libelle)<div class="note">{{ $f->libelle }}</div>@endif @if ($f->motif_ecart)<div class="note">Écart : {{ $f->motif_ecart }}</div>@endif</td>
      <td><a href="/achats/fournisseurs/{{ $f->tiers_id }}">{{ $f->tiers->nom }}</a></td>
      <td>@if ($f->commande)<a href="/achats/commandes/{{ $f->bon_commande_id }}">{{ $f->commande->numero }}</a>@else — @endif</td>
      <td data-valeur="{{ $f->date->format('Ymd') }}">{{ jour($f->date) }}</td>
      <td data-valeur="{{ $f->echeance->format('Ymd') }}">{{ jour($f->echeance) }}</td>
      <td><span class="badge {{ ['Payée' => 'ok', 'En retard' => 'danger', 'À payer' => 'alerte'][$f->etat()] ?? '' }}">{{ $f->etat() }}</span></td>
      <td class="n" data-valeur="{{ $f->montant }}">{{ fmt($f->montant, $f->devise) }}</td>
      @if ($ecrire)<td>@if (! $f->annulee && ! $f->payee())<form method="post" action="/achats/factures/{{ $f->id }}/annuler" style="margin:0" data-confirmer="Annuler la facture {{ $f->numero_fournisseur }} ? Elle sera retirée de l'échéancier." data-confirmer-bouton="Annuler la facture">@csrf<button class="btn clair petit">Annuler</button></form>@endif</td>@endif
    </tr>
    @empty
    <tr data-fixe><td colspan="{{ $ecrire ? 8 : 7 }}"><x-vide icone="facture" titre="Aucune facture" texte="Enregistrez ici les factures reçues des fournisseurs, rattachées ou non à un bon de commande."></x-vide></td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <div class="pied-liste"><span>{{ $factures->firstItem() ?? 0 }} à {{ $factures->lastItem() ?? 0 }} sur {{ $factures->total() }}</span><div class="pagination">{{ $factures->links('_pages') }}</div></div>
</div>
@endsection
