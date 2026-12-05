{{-- PDF du bon d'intervention : travaux réalisés, photos, signature du client. Maintenance::bonPdf ($i). --}}
@extends('pdf._base')
@section('cartouche')<h2>BON D'INTERVENTION</h2>N° <b>{{ $i->numero }}</b><br>{{ $i->libelleType() }}<br>Date : {{ ($i->terminee_le ?? $i->date_prevue ?? $i->created_at)->format('d/m/Y') }} @include('pdf._client', ['t' => $i->tiers])@endsection
@section('corps')
<h3>Intervention</h3>
<dl>
  <dt>Objet</dt><dd>{{ $i->titre }}</dd>
  @if ($i->equipement)<dt>Équipement</dt><dd>{{ $i->equipement->libelle() }}@if ($i->equipement->numero_serie) · N° de série {{ $i->equipement->numero_serie }}@endif</dd>@endif
  @if ($i->contrat)<dt>Contrat</dt><dd>{{ $i->contrat->reference }} · {{ $i->contrat->objet }}</dd>@endif
  <dt>Technicien</dt><dd>{{ $i->technicien?->name ?? '—' }}</dd>
  @if ($i->debut_le)<dt>Arrivée</dt><dd>{{ $i->debut_le->format('d/m/Y à H:i') }}</dd>@endif
  @if ($i->terminee_le)<dt>Fin</dt><dd>{{ $i->terminee_le->format('d/m/Y à H:i') }}</dd>@endif
  <dt>Prise en charge</dt><dd>{{ $i->couverte ? 'Couverte (contrat de maintenance ou garantie)' : 'Facturable' }}</dd>
</dl>
@if ($i->description)<h3>Problème signalé</h3><div class="cadre">{!! nl2br(e($i->description)) !!}</div>@endif
<h3>Travaux réalisés</h3>
<div class="cadre">{!! nl2br(e($i->rapport ?: '—')) !!}</div>
@php $photos = $i->photos->filter(fn ($p) => \Illuminate\Support\Facades\Storage::exists($p->fichier))->take(4); @endphp
@if ($photos->isNotEmpty())
<h3>Photos</h3>
<table width="100%"><tr>
  @foreach ($photos as $p)<td width="25%" style="padding:3px;vertical-align:top"><img src="{{ \Illuminate\Support\Facades\Storage::path($p->fichier) }}" style="width:100%;max-height:140px"><div class="doux" style="font-size:8.5px">{{ $p->nom }}</div></td>@endforeach
</tr></table>
@endif
<h3>Validation du client</h3>
<table width="100%"><tr>
  <td width="55%" class="doux" style="vertical-align:top">Le client reconnaît que l'intervention décrite ci-dessus a été réalisée.@if ($i->signee_le)<br><br>Signé par <b style="color:#0B1F3A">{{ $i->signataire }}</b><br>le {{ $i->signee_le->format('d/m/Y à H:i') }}@endif</td>
  <td width="45%" class="cadre" style="height:110px;text-align:center">
    @if ($i->signature && \Illuminate\Support\Facades\Storage::exists($i->signature))<img src="{{ \Illuminate\Support\Facades\Storage::path($i->signature) }}" style="height:100px">@else<span class="doux">Signature du client</span>@endif
  </td>
</tr></table>
@endsection
