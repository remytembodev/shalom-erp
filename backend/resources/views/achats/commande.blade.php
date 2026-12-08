{{-- Fiche d'un bon de commande : lignes commandées et reçues, réceptions, factures fournisseur et rapprochement. AchatController::show ($bc). --}}
@extends('layouts.app')
@section('titre', $bc->numero)
@section('fil')<a href="/achats">Achats</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $bc->numero }}</span>@endsection
@section('contenu')
@php
  $ecrire = auth()->user()->peut('achats', 'w');
  $aRecevoir = in_array($bc->statut, \App\Models\BonCommande::A_RECEVOIR, true);
  $recu = $bc->valeurRecue(); $facture = $bc->facture();
@endphp
<section class="identite">
  <span class="initiales grand"><x-icone nom="chariot" taille="24" /></span>
  <div class="qui">
    <h1>{{ $bc->numero }} <span class="badge {{ $bc->ton() }}">{{ $bc->statut }}</span>@if ($bc->enRetard()) <span class="badge danger">Livraison en retard</span>@endif</h1>
    <p><a href="/achats/fournisseurs/{{ $bc->tiers_id }}">{{ $bc->tiers->nom }}</a> · {{ fmt($bc->total, $bc->devise) }}</p>
  </div>
  <div class="actions">
    {{-- Action destructive à l'écart, à gauche ; l'action principale reste à droite --}}
    @if ($ecrire && ! in_array($bc->statut, ['Annulé', 'Reçu', 'Reçu partiellement'], true))
      <form method="post" action="/achats/commandes/{{ $bc->id }}/statut" style="margin:0" data-confirmer="Annuler la commande {{ $bc->numero }} ?" data-confirmer-bouton="Annuler la commande">@csrf<input type="hidden" name="action" value="annuler"><button class="btn danger">Annuler la commande</button></form>
    @endif
    <a class="btn clair" href="/achats/commandes/{{ $bc->id }}/pdf" target="_blank" rel="noopener"><x-icone nom="telecharger" taille="17" />Bon de commande (PDF)</a>
    @if ($ecrire)
      @if ($bc->modifiable())
        <a class="btn clair" href="/achats/commandes/{{ $bc->id }}/modifier"><x-icone nom="crayon" taille="17" />Modifier</a>
        <form method="post" action="/achats/commandes/{{ $bc->id }}/statut" style="margin:0">@csrf<input type="hidden" name="action" value="commander"><button class="btn or">Passer la commande</button></form>
      @endif
      @if ($bc->statut !== 'Annulé' && $bc->statut !== 'Brouillon')<a class="btn clair" href="/achats/factures/nouvelle?commande={{ $bc->id }}"><x-icone nom="facture" taille="17" />Saisir la facture fournisseur</a>@endif
      @if ($aRecevoir)<button type="button" class="btn or" data-ouvrir="reception"><x-icone nom="boite" taille="17" />Réceptionner</button>@endif
    @endif
  </div>
</section>

<div class="deux">
  <section class="carte">
    <h2>Commande</h2>
    <dl class="lecture">
      <dt>Date</dt><dd>{{ jour($bc->date) }}</dd>
      <dt>Livraison prévue</dt><dd @class(['absent' => ! $bc->livraison_prevue])>{{ $bc->livraison_prevue ? jour($bc->livraison_prevue) : 'Non précisée' }}</dd>
      <dt>Projet</dt><dd @class(['absent' => ! $bc->projet])>@if ($bc->projet)<a href="/projets/{{ $bc->projet_id }}">{{ $bc->projet->nom }}</a>@else Aucun @endif</dd>
      <dt>Établi par</dt><dd>{{ $bc->auteur?->name ?? '—' }}</dd>
    </dl>
    @if ($bc->notes)<h3>Notes</h3><p style="white-space:pre-line;margin-top:0">{{ $bc->notes }}</p>@endif
  </section>
  <section class="carte">
    <h2>Rapprochement</h2>
    <dl class="lecture">
      <dt>Commandé</dt><dd>{{ fmt($bc->total, $bc->devise) }}</dd>
      <dt>Reçu</dt><dd>{{ fmt($recu, $bc->devise) }}</dd>
      <dt>Facturé</dt><dd>{{ fmt($facture, $bc->devise) }}</dd>
      <dt>Reste à facturer</dt><dd>{{ fmt($attendu, $bc->devise) }}</dd>
    </dl>
    @if ($recu > 0 && $facture - $recu > max(0.01, $recu * \App\Support\Achats::TOLERANCE))
      <p><span class="badge alerte">Facturé {{ fmt($facture - $recu, $bc->devise) }} de plus que reçu</span> — voir le motif indiqué sur la facture.</p>
    @endif
  </section>
</div>

<section class="carte liste">
  <h2 style="padding:0 0 8px">Lignes <span class="note">— {{ $bc->lignes->count() }}</span></h2>
  <div class="defile"><table>
    <thead><tr><th>Désignation</th><th class="n">Commandé</th><th class="n">Reçu</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr></thead>
    <tbody>
    @foreach ($bc->lignes as $l)
    <tr><td>{{ $l->designation }}@if ($l->article)<div class="note"><a href="/stock/{{ $l->article_id }}">Stock : {{ $l->article->nom }}</a></div>@endif</td>
      <td class="n">{{ \App\Support\Stock::qte($l->quantite) }}</td>
      <td class="n">{{ \App\Support\Stock::qte($l->quantite_recue) }}@if ($l->quantite_recue > 0 && $l->reste() > 0)<div class="note">reste {{ \App\Support\Stock::qte($l->reste()) }}</div>@elseif ($l->reste() <= 0) <span class="badge ok">complet</span>@endif</td>
      <td class="n">{{ fmt($l->prix) }}</td><td class="n">{{ fmt($l->montant()) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="4" class="n"><b>Total</b></td><td class="n"><b>{{ fmt($bc->total, $bc->devise) }}</b></td></tr></tfoot>
  </table></div>
</section>

<div class="deux">
  <section class="carte">
    <h2>Réceptions</h2>
    @forelse ($bc->receptions as $rc)
      <p style="margin:0 0 10px"><b>{{ jour($rc->date) }}</b>@if ($rc->reference) · BL {{ $rc->reference }}@endif · {{ $rc->auteur?->name }}
        <br><span class="note">{{ $rc->lignes->map(fn ($x) => \App\Support\Stock::qte($x->quantite).' × '.$x->ligne->designation)->implode(' ; ') }}</span></p>
    @empty
      <p class="note" style="margin-top:0">Rien de reçu pour l'instant.</p>
    @endforelse
  </section>
  <section class="carte">
    <h2>Factures fournisseur</h2>
    @forelse ($bc->factures as $f)
      <p style="margin:0 0 10px"><b>{{ $f->numero_fournisseur }}</b> · {{ jour($f->date) }} · {{ fmt($f->montant, $f->devise) }}
        <span class="badge {{ ['Payée' => 'ok', 'En retard' => 'danger', 'À payer' => 'alerte'][$f->etat()] ?? '' }}">{{ $f->etat() }}</span>
        @if ($f->motif_ecart)<br><span class="note">Écart justifié : {{ $f->motif_ecart }}</span>@endif</p>
    @empty
      <p class="note" style="margin-top:0">Aucune facture enregistrée.</p>
    @endforelse
  </section>
</div>

@if ($ecrire && $aRecevoir)
<x-panneau id="reception" titre="Réceptionner la commande {{ $bc->numero }}">
  <form method="post" action="/achats/commandes/{{ $bc->id }}/receptions">@csrf<input type="hidden" name="_panneau" value="reception">
    <div class="champs-panneau">
      <div class="champs">
        <label>Date de réception<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <label>Bon de livraison du fournisseur<input name="reference" value="{{ old('reference') }}" placeholder="N° du BL"></label>
      </div>
      <p class="note" style="margin:0">Quantités effectivement livrées (pré-remplies avec ce qui reste attendu). Les articles du stock y entrent au prix de la commande.</p>
      @foreach ($bc->lignes->filter(fn ($l) => $l->reste() > 0) as $l)
        <label>{{ $l->designation }} <span class="note">— reste {{ \App\Support\Stock::qte($l->reste()) }}{{ $l->article ? ' · entre en stock' : '' }}</span>
          <input name="quantites[{{ $l->id }}]" value="{{ old('quantites.'.$l->id, $l->reste() + 0) }}" inputmode="decimal"></label>
      @endforeach
      <label>Remarques<textarea name="notes" rows="2" placeholder="Colis abîmé, article manquant…">{{ old('notes') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer la réception</button></div>
  </form>
</x-panneau>
@endif
@endsection
