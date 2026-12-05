{{-- Création d'un devis à partir d'une opportunité. DevisController::create. --}}
@extends('layouts.app')
@section('titre', 'Nouveau devis')
@section('contenu')
<div class="entete"><div><h1>Nouveau devis</h1><p>{{ $o->tiers->nom }} — {{ $o->titre }}</p></div></div>
<form method="post" action="/devis" class="carte">@csrf
  <input type="hidden" name="opportunite_id" value="{{ $o->id }}">
  <div class="champs">
    <label>Devise<select name="devise">@foreach (['USD', 'CDF'] as $d)<option @selected(old('devise', $o->devise) === $d)>{{ $d }}</option>@endforeach</select></label>
    <label>Remise (%)<input name="remise_pct" value="{{ old('remise_pct', 0) }}" inputmode="decimal" placeholder="0"></label>
    <label>Taxe (%)<input name="taxe_pct" value="{{ old('taxe_pct', 0) }}" inputmode="decimal" placeholder="16"></label>
    <label>Valable jusqu'au<input type="date" name="valide_jusqu" value="{{ old('valide_jusqu', today()->addDays((int) \App\Support\Erp::param('validite_devis_jours'))->toDateString()) }}" min="{{ today()->toDateString() }}" required></label>
  </div>
  <h3>Lignes</h3>
  <p class="note">Choisissez un service du catalogue ou saisissez une désignation libre. Si le prix est laissé vide, celui du catalogue est repris. Autant de lignes que nécessaire : une nouvelle ligne apparaît dès que vous remplissez la dernière.</p>
  @php
    $lignes = array_values(array_filter(old('lignes', []), fn ($l) => trim($l['designation'] ?? '') !== '' || ! empty($l['service_id'])));
    $lignes[] = ['service_id' => '', 'designation' => '', 'quantite' => 1, 'prix' => ''];
    $optionsServices = fn ($choisi) => $services->map(fn ($s) => '<option value="'.$s->id.'" data-designation="'.e($s->nom).'" data-prix="'.e($s->prix).'"'.($choisi == $s->id ? ' selected' : '').'>'.e($s->nom).' ('.e(fmt($s->prix, $s->devise)).')</option>')->implode('');
  @endphp
  <div class="defile"><table class="lignes" id="lignes-devis" data-lignes>
    <thead><tr><th>Service du catalogue</th><th>Désignation</th><th style="width:110px">Quantité</th><th style="width:150px">Prix unitaire</th><th class="n">Montant</th><th><span class="visuellement-cache">Retirer</span></th></tr></thead>
    <tbody>
    @foreach ($lignes as $i => $l)
    <tr>
      <td><select name="lignes[{{ $i }}][service_id]" aria-label="Service du catalogue"><option value="">—</option>{!! $optionsServices($l['service_id'] ?? null) !!}</select></td>
      <td><input name="lignes[{{ $i }}][designation]" value="{{ $l['designation'] ?? '' }}" aria-label="Désignation"></td>
      <td><input name="lignes[{{ $i }}][quantite]" value="{{ $l['quantite'] ?? 1 }}" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[{{ $i }}][prix]" value="{{ $l['prix'] ?? '' }}" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td>
    </tr>
    @endforeach
    </tbody>
  </table></div>
  <template data-modele>
    <tr>
      <td><select name="lignes[__i__][service_id]" aria-label="Service du catalogue"><option value="">—</option>{!! $optionsServices(null) !!}</select></td>
      <td><input name="lignes[__i__][designation]" aria-label="Désignation"></td>
      <td><input name="lignes[__i__][quantite]" value="1" inputmode="decimal" aria-label="Quantité"></td>
      <td><input name="lignes[__i__][prix]" inputmode="decimal" aria-label="Prix unitaire"></td>
      <td class="montant" data-montant></td>
      <td class="retirer"><button type="button" class="btn-retirer" data-retirer-ligne aria-label="Retirer la ligne">✕</button></td>
    </tr>
  </template>
  <div class="pied-lignes">
    <button type="button" class="btn clair petit" data-ajouter-ligne="lignes-devis"><x-icone nom="plus" taille="16" trait="2.25" />Ajouter une ligne</button>
    <dl class="totaux-lignes" aria-live="polite">
      <dt>Total hors taxe</dt><dd data-total="ht">0,00</dd>
      <dt>Après remise</dt><dd data-total="net">0,00</dd>
      <dt>Taxe</dt><dd data-total="taxe">0,00</dd>
      <dt class="fort">Total</dt><dd class="fort" data-total="ttc">0,00</dd>
    </dl>
  </div>
  <p><button class="btn">Créer le devis</button> <a class="btn clair" href="/opportunites/{{ $o->id }}">Annuler</a></p>
</form>
@endsection
