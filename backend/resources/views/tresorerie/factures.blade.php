{{-- Liste des factures clients : recherche, onglets par statut, filtres client / devise / période, totaux par devise, export. FactureController::index. --}}
@extends('layouts.app')
@section('titre', 'Factures')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Factures clients</span>@endsection
@section('contenu')
@php
  $base = request()->except(['page', 'statut']);
  $filtres = array_filter([
    'client' => request('client') ? 'Client : '.($clients->firstWhere('id', request('client'))?->nom ?? '?') : null,
    'devise' => request('devise') ? 'Devise : '.request('devise') : null,
    'du' => request('du') ? 'Depuis le '.jour(request('du')) : null,
    'au' => request('au') ? "Jusqu'au ".jour(request('au')) : null,
  ]);
  $sans = fn ($cle) => '/factures?'.http_build_query(request()->except(['page', $cle]));
  $ton = fn ($f) => match (true) { $f->enRetard() => 'danger', $f->statut() === 'Payée' => 'ok', $f->statut() === 'Partielle' => 'alerte', $f->statut() === 'Soldée par avoir' => 'info', default => '' };
@endphp
<div class="entete">
  <div><h1>Factures clients</h1><p>{{ pluriel($factures->total(), 'facture(s) dans la sélection') }}</p></div>
  <div class="actions">
    <a class="btn clair" href="/factures?{{ http_build_query(request()->except('page') + ['format' => 'csv']) }}"><x-icone nom="telecharger" taille="18" />Exporter</a>
    @if (auth()->user()->peut('tresorerie', 'w'))<a class="btn or" href="/factures/nouvelle"><x-icone nom="plus" taille="18" trait="2.25" />Nouvelle facture</a>@endif
  </div>
</div>

@if ($totaux->isNotEmpty())
<div class="kpis">
  @foreach ($totaux as $t)
  <div class="kpi {{ $loop->first ? 'sombre' : '' }}">
    <p class="etiquette">Reste à encaisser · {{ $t->devise }}</p>
    <div class="chiffre">{{ fmt($t->reste) }} <small>{{ $t->devise }}</small></div>
    <span class="tendance neutre">{{ pluriel($t->nombre, 'facture(s)') }} · facturé {{ fmt($t->facture) }} · encaissé {{ fmt($t->encaisse) }}</span>
  </div>
  @endforeach
</div>
@endif

<div class="carte liste">
  <nav class="vues" aria-label="Statut">
    @foreach (\App\Http\Controllers\FactureController::VUES as $v)
      <a href="/factures?{{ http_build_query($base + ($v === 'Toutes' ? [] : ['statut' => $v])) }}" @if ($vue === $v) aria-current="page" @endif>{{ $v }}<span class="n">{{ $compteurs[$v] }}</span></a>
    @endforeach
  </nav>
  <form class="outils" method="get" role="search">
    @foreach (request()->only(['statut', 'client', 'devise', 'du', 'au']) as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <label class="champ-rech"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Numéro de facture ou client"></label>
    <details class="deroulant filtres">
      <summary class="btn clair"><x-icone nom="filtre" taille="16" />Filtres @if (count($filtres))<span class="badge marque">{{ count($filtres) }}</span>@endif</summary>
      <div class="deroulant-panneau">
        <label>Client<select name="client"><option value="">Tous</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected(request('client') == $c->id)>{{ $c->nom }}</option>@endforeach</select></label>
        <label>Devise<select name="devise"><option value="">Toutes</option>@foreach (['USD', 'CDF'] as $d)<option @selected(request('devise') === $d)>{{ $d }}</option>@endforeach</select></label>
        <div class="deux-champs"><label>Émise du<input type="date" name="du" value="{{ request('du') }}"></label><label>au<input type="date" name="au" value="{{ request('au') }}"></label></div>
        <div class="actions fin" style="margin-top:16px"><a class="btn clair petit" href="/factures{{ $vue !== 'Toutes' ? '?statut='.urlencode($vue) : '' }}">Réinitialiser</a><button class="btn clair petit">Appliquer</button></div>
      </div>
    </details>
    <button class="btn clair visuellement-cache">Rechercher</button>
  </form>
  @if (count($filtres) || request('q'))
  <div class="filtres-pastilles" aria-label="Filtres actifs">
    @if (request('q'))<span class="pastille-filtre">« {{ request('q') }} »<a href="{{ $sans('q') }}" aria-label="Retirer la recherche"><x-icone nom="croix" taille="14" /></a></span>@endif
    @foreach ($filtres as $cle => $texte)
      <span class="pastille-filtre">{{ $texte }}<a href="{{ $sans($cle) }}" aria-label="Retirer le filtre {{ $texte }}"><x-icone nom="croix" taille="14" /></a></span>
    @endforeach
    <a class="lien-discret" href="/factures{{ $vue !== 'Toutes' ? '?statut='.urlencode($vue) : '' }}">Tout effacer</a>
  </div>
  @endif
  <div class="defile"><table data-triable>
    <thead><tr><th>Numéro</th><th>Client</th><th>Date</th><th>Échéance</th><th class="n">Total</th><th class="n">Encaissé</th><th class="n">Reste</th><th>Statut</th></tr></thead><tbody>
    @forelse ($factures as $f)
    <tr data-href="/factures/{{ $f->id }}">
      <td style="white-space:nowrap"><a href="/factures/{{ $f->id }}"><b>{{ $f->numero }}</b></a></td>
      <td>{{ $f->tiers->nom }}</td>
      <td data-valeur="{{ $f->date->format('Ymd') }}">{{ jour($f->date) }}</td>
      <td data-valeur="{{ $f->echeance->format('Ymd') }}">{{ jour($f->echeance) }}</td>
      <td class="n" data-valeur="{{ $f->total }}">{{ fmt($f->total, $f->devise) }}@if ($f->montant_avoirs > 0)<div class="note">avoir −{{ fmt($f->montant_avoirs) }}</div>@endif</td>
      <td class="n" data-valeur="{{ $f->paye() }}">{{ fmt($f->paye(), $f->devise) }}</td>
      <td class="n" data-valeur="{{ $f->reste() }}">{{ $f->reste() > 0 ? fmt($f->reste(), $f->devise) : '—' }}</td>
      <td><span class="badge {{ $ton($f) }}">{{ $f->statut() }}{{ $f->enRetard() ? ' · en retard' : '' }}</span></td>
    </tr>
    @empty
    <tr data-fixe><td colspan="8"><x-vide icone="facture" titre="{{ request('q') || count($filtres) ? 'Aucune facture ne correspond' : 'Aucune facture' }}" texte="{{ request('q') || count($filtres) ? 'Modifiez la recherche ou retirez un filtre.' : '' }}" /></td></tr>
    @endforelse
  </tbody></table></div>
  <div class="pied-liste"><span>{{ $factures->firstItem() ?? 0 }} à {{ $factures->lastItem() ?? 0 }} sur {{ $factures->total() }}</span><div class="pagination">{{ $factures->links('_pages') }}</div></div>
</div>
@endsection
