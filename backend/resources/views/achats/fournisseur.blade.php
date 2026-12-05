{{-- Fiche fournisseur : coordonnées, commandes, factures et dettes. AchatController::fournisseur ($t). --}}
@extends('layouts.app')
@section('titre', $t->nom)
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><a href="/achats/fournisseurs">Fournisseurs</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $t->nom }}</span>@endsection
@section('contenu')
@php $ecrire = auth()->user()->peut('achats', 'w'); @endphp
<section class="identite">
  <x-initiales :nom="$t->nom" taille="grand" />
  <div class="qui"><h1>{{ $t->nom }}</h1><p>{{ $t->secteur ?: 'Fournisseur' }}@if ($dettes->isNotEmpty()) · à payer : {{ $dettes->map(fn ($m, $d) => fmt($m, $d))->implode(' · ') }}@endif</p></div>
  @if ($ecrire)<div class="actions">
    <button type="button" class="btn clair" data-ouvrir="modifier"><x-icone nom="crayon" taille="17" />Modifier</button>
    <a class="btn clair" href="/achats/factures/nouvelle?fournisseur={{ $t->id }}"><x-icone nom="facture" taille="17" />Facture</a>
    <a class="btn or" href="/achats/commandes/nouvelle?fournisseur={{ $t->id }}"><x-icone nom="plus" taille="17" trait="2.25" />Bon de commande</a>
  </div>@endif
</section>

<div class="trois">
  <section class="carte">
    <h2>Coordonnées</h2>
    <dl class="lecture">
      <dt>Contact</dt><dd @class(['absent' => ! $t->contact])>{{ $t->contact ?: 'Non renseigné' }}</dd>
      <dt>Téléphone</dt><dd @class(['absent' => ! $t->telephone])>@if ($t->telephone)<a href="tel:{{ $t->telephone }}">{{ $t->telephone }}</a>@else Non renseigné @endif</dd>
      <dt>E-mail</dt><dd @class(['absent' => ! $t->email])>@if ($t->email)<a href="mailto:{{ $t->email }}">{{ $t->email }}</a>@else Non renseigné @endif</dd>
      <dt>Adresse</dt><dd @class(['absent' => ! $t->adresse])>{{ $t->adresse ?: 'Non renseignée' }}</dd>
    </dl>
  </section>
  <section class="carte">
    <h2>Commandes <span class="note">— {{ $commandes->count() }}</span></h2>
    @forelse ($commandes as $c)
      <p style="margin:0 0 8px"><a href="/achats/commandes/{{ $c->id }}">{{ $c->numero }}</a> · {{ jour($c->date) }} · {{ fmt($c->total, $c->devise) }} <span class="badge {{ $c->ton() }}">{{ $c->statut }}</span></p>
    @empty
      <p class="note" style="margin-top:0">Aucune commande.</p>
    @endforelse
  </section>
  <section class="carte">
    <h2>Factures <span class="note">— {{ $factures->count() }}</span></h2>
    @forelse ($factures as $f)
      <p style="margin:0 0 8px"><b>{{ $f->numero_fournisseur }}</b> · {{ jour($f->date) }} · {{ fmt($f->montant, $f->devise) }}
        <span class="badge {{ ['Payée' => 'ok', 'En retard' => 'danger', 'À payer' => 'alerte'][$f->etat()] ?? '' }}">{{ $f->etat() }}</span>
        @if ($f->commande)<br><span class="note"><a href="/achats/commandes/{{ $f->bon_commande_id }}">{{ $f->commande->numero }}</a></span>@endif</p>
    @empty
      <p class="note" style="margin-top:0">Aucune facture.</p>
    @endforelse
  </section>
</div>

@if ($ecrire)
<x-panneau id="modifier" titre="Modifier {{ $t->nom }}">
  <form method="post" action="/achats/fournisseurs/{{ $t->id }}">@csrf<input type="hidden" name="_panneau" value="modifier">
    <div class="champs-panneau">@include('achats._champs-fournisseur', ['t' => $t])</div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif
@endsection
