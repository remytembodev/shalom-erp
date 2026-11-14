{{-- Choix du service puis de la personne : la liste des personnes se limite au service choisi. --}}
@php
  $sansService = $utilisateurs->filter(fn ($x) => ! $departements->contains(fn ($d) => $d->responsable_id === $x->id || $d->membres->contains('id', $x->id)));
@endphp
<div class="champs">
  <label>Service<select name="departement_id" data-service-pour="{{ $prefixe }}-personne">
    <option value="">Aucun service en particulier</option>
    @foreach ($departements as $d)<option value="{{ $d->id }}" @selected((string) $serviceChoisi === (string) $d->id)>{{ $d->nom }}{{ $d->responsable ? ' · chef : '.$d->responsable->name : '' }}</option>@endforeach
  </select></label>
  <label>Personne<select name="affecte_a" id="{{ $prefixe }}-personne">
    <option value="">Le chef du service, ou personne</option>
    @foreach ($departements as $d)
      <optgroup label="{{ $d->nom }}" data-service="{{ $d->id }}">
        @foreach (collect([$d->responsable])->filter()->merge($d->membres)->unique('id') as $x)
          <option value="{{ $x->id }}" @selected((string) $personneChoisie === (string) $x->id)>{{ $x->name }}{{ $d->responsable_id === $x->id ? ' (chef de service)' : '' }}</option>
        @endforeach
      </optgroup>
    @endforeach
    @if ($sansService->isNotEmpty())
      <optgroup label="Sans service" data-service="">
        @foreach ($sansService as $x)<option value="{{ $x->id }}" @selected((string) $personneChoisie === (string) $x->id)>{{ $x->name }} ({{ $x->libelleRole() }})</option>@endforeach
      </optgroup>
    @endif
  </select></label>
</div>
