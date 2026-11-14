@extends('layouts.app')
@section('titre', 'Demandes de dépense')
@section('contenu')
@php $u = auth()->user(); @endphp
<div class="entete"><div><h1>Demandes de dépense</h1><p>Jusqu'à {{ fmt(\App\Support\Erp::param('seuil_validation_usd'), 'USD') }}, la demande est approuvée d'office. Au-delà, la direction doit l'approuver avant le décaissement.</p></div></div>
<div class="carte">
  <h2>Nouvelle demande</h2>
  <form method="post" action="/demandes" enctype="multipart/form-data">@csrf
    <div class="champs">
      <label>Montant<input name="montant" inputmode="decimal" required></label>
      <label>Devise<select name="devise"><option>USD</option><option>CDF</option></select></label>
      <label>Catégorie<select name="categorie_id"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</select></label>
      <label>Projet<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}">{{ $p->nom }}</option>@endforeach</select></label>
      <label>Poste budgétaire<select name="poste"><option value="">—</option>@foreach (\App\Models\Projet::POSTES as $po)<option>{{ $po }}</option>@endforeach</select></label>
      <label class="large">Motif<input name="motif" required></label>
      <label class="large">Justificatif (photo ou PDF du devis, du reçu — facultatif)<input type="file" name="justificatif" accept="image/*,.pdf" capture="environment"></label>
    </div><p><button class="btn or">Envoyer la demande</button></p>
  </form>
</div>
<div class="carte defile"><table>
  <tr><th>N°</th><th>Date</th><th>Demandeur</th><th>Motif</th><th>Projet</th><th class="n">Montant</th><th>Statut</th><th></th></tr>
  @forelse ($demandes as $d)
  <tr><td>{{ $d->id }}</td><td>{{ jour($d->date) }}</td><td>{{ $d->demandeur?->name }}</td><td>{{ $d->motif }}<div class="note">{{ $d->categorie?->nom }}@if ($d->justificatif) · <a href="/demandes/{{ $d->id }}/justificatif" target="_blank">Justificatif</a>@endif</div>@if ($d->motif_rejet)<div class="note" style="color:var(--danger)">Rejet : {{ $d->motif_rejet }}</div>@endif</td><td>{{ $d->projet?->nom }}</td>
    <td class="n">{{ fmt($d->montant, $d->devise) }}</td>
    <td><span class="badge {{ ['En attente' => 'alerte', 'Approuvée' => 'marque', 'Rejetée' => 'danger', 'Payée' => 'ok'][$d->statut] ?? '' }}">{{ $d->statut }}</span>@if ($d->valideur)<div class="note">par {{ $d->valideur->name }}</div>@endif</td>
    <td>
      @if ($d->statut === 'En attente' && $u->peut('valider'))
      <form class="ligne" method="post" action="/demandes/{{ $d->id }}/decision" style="min-width:220px">@csrf
        <label class="visuellement-cache" for="rejet-{{ $d->id }}">Motif en cas de rejet</label>
        <input id="rejet-{{ $d->id }}" name="motif_rejet" placeholder="Motif si vous rejetez" style="margin:0;min-height:36px;flex:1 1 140px">
        <button class="btn petit" name="decision" value="Approuvée">Approuver</button><button class="btn danger petit" name="decision" value="Rejetée">Rejeter</button></form>
      @elseif ($d->statut === 'Approuvée' && $u->peut('tresorerie', 'w'))
      <form class="ligne" method="post" action="/demandes/{{ $d->id }}/payer" data-confirmer="Décaisser cette dépense ?">@csrf
        <select name="compte_id" style="width:auto">@foreach ($comptes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</select><button class="btn clair petit">Décaisser</button></form>
      @endif
    </td></tr>
  @empty <tr><td colspan="8" class="note">Aucune demande.</td></tr>
  @endforelse
</table></div>
@endsection
