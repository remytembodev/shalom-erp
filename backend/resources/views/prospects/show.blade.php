@extends('layouts.app')
@section('titre', $t->nom)
@section('contenu')
<div class="entete">
  <div><h1>{{ $t->nom }} <span class="badge {{ $t->type === 'client' ? 'ok' : 'marque' }}">{{ ucfirst($t->type) }}</span></h1>
    <p>{{ $t->contact }} {{ $t->telephone ? '· '.$t->telephone : '' }} {{ $t->email ? '· '.$t->email : '' }} · Commercial : {{ $t->commercial?->name ?? 'non attribué' }}</p></div>
  <a class="btn clair" href="/prospects">Retour à la liste</a>
</div>
<div class="deux">
<div>
  <div class="carte">
    <h2>Opportunités</h2>
    @forelse ($t->opportunites as $o)
      <p style="margin:0 0 8px"><a href="/opportunites/{{ $o->id }}"><b>{{ $o->titre }}</b></a> — {{ fmt($o->montant, $o->devise) }}
      <span class="badge {{ $o->etape === 'Gagné' ? 'ok' : ($o->etape === 'Perdu' ? 'danger' : 'marque') }}">{{ $o->etape }}</span></p>
    @empty <p class="note">Aucune opportunité.</p>
    @endforelse
    @if ($modifiable)
    <details><summary>Nouvelle opportunité</summary>
      <form method="post" action="/opportunites">@csrf<input type="hidden" name="tiers_id" value="{{ $t->id }}">
        <div class="champs">
          <label class="large">Intitulé<input name="titre" required></label>
          <label class="large">Service demandé<input name="service"></label>
          <label>Montant estimé<input name="montant" inputmode="decimal" required></label>
          <label>Devise<select name="devise"><option>USD</option><option>CDF</option></select></label>
          <label>Probabilité (%)<input type="number" name="probabilite" value="50" min="0" max="100" required></label>
          <label>Conclusion prévue<input type="date" name="date_prevue"></label>
        </div><p><button class="btn">Créer l'opportunité</button></p>
      </form>
    </details>
    @endif
  </div>

  <div class="carte">
    <h2>Relances</h2>
    @forelse ($t->relances as $x)
      <form method="post" action="/relances/{{ $x->id }}/fait" style="margin:0 0 8px">@csrf
        @if ($x->fait)<span class="badge ok">Fait</span>@elseif ($x->enRetard())<span class="badge danger">En retard</span>@else<span class="badge alerte">Prévu</span>@endif
        {{ jour($x->echeance) }} — {{ $x->libelle }} <span class="note">({{ $x->user?->name }})</span>
        @if (! $x->fait && $modifiable)<button class="btn clair petit">Marquer fait</button>@endif
      </form>
    @empty <p class="message alerte">Aucune prochaine action planifiée pour cette fiche.</p>
    @endforelse
    @if ($modifiable)
    <form class="ligne" method="post" action="/prospects/{{ $t->id }}/relances">@csrf
      <label>Prochaine action<input name="libelle" placeholder="Rappeler pour le devis" required></label>
      <label class="etroit">Date<input type="date" name="echeance" value="{{ today()->addDays(3)->toDateString() }}" required></label>
      <button class="btn">Planifier</button>
    </form>
    @endif
  </div>

  <div class="carte">
    <h2>Fiche</h2>
    @if ($modifiable)
    <form method="post" action="/prospects/{{ $t->id }}">@csrf @include('prospects._champs')<p><button class="btn">Mettre à jour</button></p></form>
    @else
    <dl><dt>Adresse</dt><dd>{{ $t->adresse ?: '—' }}</dd><dt>Secteur</dt><dd>{{ $t->secteur ?: '—' }}</dd><dt>Origine</dt><dd>{{ $t->origine ?: '—' }}</dd></dl>
    @endif
  </div>
</div>
<div>
  <div class="carte">
    <h2>Historique des échanges</h2>
    @if ($modifiable)
    <form method="post" action="/prospects/{{ $t->id }}/interactions">@csrf
      <div class="champs">
        <label>Type<select name="type">@foreach (\App\Models\Interaction::TYPES as $ty)<option>{{ $ty }}</option>@endforeach</select></label>
        <label>Date<input type="date" name="date" value="{{ today()->toDateString() }}" required></label>
        <label class="large">Compte rendu<textarea name="compte_rendu" rows="2" required></textarea></label>
      </div><p><button class="btn">Ajouter l'échange</button></p>
    </form>
    @endif
    @forelse ($t->interactions as $i)
      <p style="margin:0 0 10px"><span class="badge">{{ $i->type }}</span> <b>{{ jour($i->date) }}</b> <span class="note">par {{ $i->user?->name }}</span><br>{{ $i->compte_rendu }}</p>
    @empty <p class="note">Aucun échange enregistré.</p>
    @endforelse
  </div>
  <div class="carte">
    <h2>Documents</h2>
    @foreach ($t->documents as $d)<p style="margin:0 0 6px"><a href="/documents/{{ $d->id }}">{{ $d->nom }}</a> <span class="note">{{ jour($d->created_at) }}</span></p>@endforeach
    @if ($modifiable)
    <form class="ligne" method="post" action="/prospects/{{ $t->id }}/documents" enctype="multipart/form-data">@csrf
      <label>Ajouter un fichier (10 Mo max.)<input type="file" name="fichier" required></label><button class="btn clair">Joindre</button>
    </form>
    @endif
  </div>
</div>
</div>
@endsection
