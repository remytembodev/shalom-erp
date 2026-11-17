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
  </div>
  <h3>Lignes</h3>
  <p class="note">Choisissez un service du catalogue ou saisissez une désignation libre. Si le prix est laissé vide, celui du catalogue est repris.</p>
  <div class="defile"><table>
    <tr><th>Service du catalogue</th><th>Désignation</th><th>Quantité</th><th>Prix unitaire</th></tr>
    @for ($i = 0; $i < 8; $i++)
    <tr>
      <td><select name="lignes[{{ $i }}][service_id]"><option value="">—</option>@foreach ($services as $s)<option value="{{ $s->id }}" @selected(old("lignes.$i.service_id") == $s->id)>{{ $s->nom }} ({{ fmt($s->prix, $s->devise) }})</option>@endforeach</select></td>
      <td><input name="lignes[{{ $i }}][designation]" value="{{ old("lignes.$i.designation") }}"></td>
      <td style="width:110px"><input name="lignes[{{ $i }}][quantite]" value="{{ old("lignes.$i.quantite", 1) }}" inputmode="decimal"></td>
      <td style="width:150px"><input name="lignes[{{ $i }}][prix]" value="{{ old("lignes.$i.prix") }}" inputmode="decimal"></td>
    </tr>
    @endfor
  </table></div>
  <p><button class="btn">Créer le devis</button> <a class="btn clair" href="/opportunites/{{ $o->id }}">Annuler</a></p>
</form>
@endsection
