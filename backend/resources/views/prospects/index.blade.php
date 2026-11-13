@extends('layouts.app')
@section('titre', 'Prospects et clients')
@section('contenu')
<div class="entete">
  <div><h1>Prospects et clients</h1><p>{{ $tiers->total() }} fiche(s)</p></div>
  <div class="actions">
    <a class="btn clair" href="/prospects/export?{{ http_build_query(request()->query()) }}">Exporter (Excel/CSV)</a>
    @if (auth()->user()->peut('prospects', 'w'))<a class="btn or" href="/prospects/nouveau"><x-icone nom="plus" taille="18" trait="2.25" />Nouveau prospect</a>@endif
  </div>
</div>
<div class="carte">
  <form class="ligne" method="get">
    <label>Recherche<input name="q" value="{{ request('q') }}" placeholder="Nom, contact, téléphone, e-mail"></label>
    <label class="etroit">Type<select name="type"><option value="">Tous</option>@foreach (['prospect' => 'Prospects', 'client' => 'Clients', 'fournisseur' => 'Fournisseurs'] as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></label>
    <label>Commercial<select name="commercial"><option value="">Tous</option>@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected(request('commercial') == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
    <label>Secteur<select name="secteur"><option value="">Tous</option>@foreach ($secteurs as $s)<option @selected(request('secteur') === $s)>{{ $s }}</option>@endforeach</select></label>
    <label>Origine<select name="origine"><option value="">Toutes</option>@foreach (\App\Models\Tiers::ORIGINES as $o)<option @selected(request('origine') === $o)>{{ $o }}</option>@endforeach</select></label>
    <label class="etroit">Créé du<input type="date" name="du" value="{{ request('du') }}"></label>
    <label class="etroit">au<input type="date" name="au" value="{{ request('au') }}"></label>
    <button class="btn clair">Filtrer</button>
  </form>
</div>
<div class="carte defile">
  <table>
    <tr><th>Nom</th><th>Type</th><th>Contact</th><th>Téléphone</th><th>Secteur</th><th>Origine</th><th>Commercial</th></tr>
    @forelse ($tiers as $t)
    <tr><td><a href="/prospects/{{ $t->id }}"><b>{{ $t->nom }}</b></a></td>
      <td><span class="badge {{ $t->type === 'client' ? 'ok' : ($t->type === 'prospect' ? 'marque' : '') }}">{{ ucfirst($t->type) }}</span></td>
      <td>{{ $t->contact }}</td><td>{{ $t->telephone }}</td><td>{{ $t->secteur }}</td><td>{{ $t->origine }}</td><td>{{ $t->commercial?->name ?? '—' }}</td></tr>
    @empty <tr><td colspan="7" class="note">Aucune fiche ne correspond.</td></tr>
    @endforelse
  </table>
  <div class="pagination">{{ $tiers->links('_pages') }}</div>
</div>
@if (auth()->user()->peut('prospects', 'w'))
<div class="carte">
  <details><summary>Importer des prospects depuis Excel (fichier CSV)</summary>
    <p class="note">Colonnes attendues, dans cet ordre : nom ; contact ; téléphone ; e-mail ; adresse ; secteur ; origine. Les doublons sont ignorés.</p>
    <form class="ligne" method="post" action="/prospects/import" enctype="multipart/form-data">@csrf
      <label>Fichier CSV<input type="file" name="fichier" accept=".csv,text/csv" required></label><button class="btn">Importer</button>
    </form>
  </details>
</div>
@endif
@endsection
