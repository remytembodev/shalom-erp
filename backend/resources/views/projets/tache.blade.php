{{-- Fiche d'une tâche : commentaires, photos, temps, planification ; lien vers le projet seulement si $voitProjet. TacheController::show ($t). --}}
@extends('layouts.app')
@section('titre', $t->titre)
@section('contenu')
@php $total = $t->temps->sum('heures'); @endphp
<div class="entete">
  <div><h1>{{ $t->titre }} <span class="badge {{ $t->statut === 'Terminé' ? 'ok' : ($t->enRetard() ? 'danger' : 'marque') }}">{{ $t->statut }}{{ $t->enRetard() ? ' · en retard' : '' }}</span></h1>
    <p>@if ($voitProjet)<a href="/projets/{{ $t->projet_id }}">{{ $t->projet->nom }}</a>@else{{ $t->projet->nom }}@endif{{ $t->phase ? ' · '.$t->phase->nom : '' }} · Responsable : {{ $t->responsable?->name ?? 'non attribuée' }} · {{ jour($t->debut) }} → {{ jour($t->echeance) }}</p></div>
  <div class="actions">@if ($voitProjet)<a class="btn clair" href="/projets/{{ $t->projet_id }}/gantt">Gantt</a><a class="btn clair" href="/projets/{{ $t->projet_id }}">Retour au projet</a>@else<a class="btn clair" href="/mes-taches">Mes tâches</a>@endif</div>
</div>
@if ($t->bloquee())<div class="message alerte">Cette tâche dépend de « @if ($voitPrecedente)<a href="/taches/{{ $t->depend_de }}">{{ $t->precedente->titre }}</a>@else{{ $t->precedente->titre }}@endif », qui n'est pas encore terminée.</div>@endif
@if (! $voitProjet && $t->projet->tiers)<p class="note" style="margin:-6px 0 14px">Lieu d'intervention : <b>{{ $t->projet->tiers->nom }}</b>{{ $t->projet->tiers->adresse ? ' · '.$t->projet->tiers->adresse : '' }}</p>@endif
<div class="deux">
<div>
  <div class="carte">
    <h2>Commentaires</h2>
    @forelse ($t->commentaires as $c)
      <p style="margin:0 0 10px"><b>{{ $c->user->name }}</b> <span class="note">{{ $c->created_at->format('d/m/Y H:i') }}</span><br><span style="white-space:pre-line">{{ $c->texte }}</span></p>
    @empty <p class="note">Aucun commentaire.</p>
    @endforelse
    <form method="post" action="/taches/{{ $t->id }}/commentaires">@csrf
      <label>Ajouter un commentaire<textarea name="texte" rows="2" required placeholder="Où en est la tâche, un point à signaler…"></textarea></label>
      <p><button class="btn clair">Publier</button></p>
    </form>
  </div>
  <div class="carte">
    <h2>Photos d'intervention</h2>
    @if ($t->photos->isNotEmpty())
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:10px;margin-bottom:12px">
        @foreach ($t->photos as $p)
          <a href="/documents/{{ $p->id }}?voir=1" target="_blank" rel="noopener" style="text-decoration:none;color:inherit">
            <img src="/documents/{{ $p->id }}?voir=1" alt="{{ $p->nom }}" loading="lazy" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:10px;background:var(--trait-fin)">
            <span class="note" style="display:block;font-size:.8rem">{{ $p->nom }} · {{ $p->user?->name }}</span>
          </a>
        @endforeach
      </div>
    @else <p class="note">Aucune photo.</p>
    @endif
    @if ($peutSaisir)
    <form method="post" action="/taches/{{ $t->id }}/photos" enctype="multipart/form-data">@csrf
      <label>Photo<input type="file" name="justificatif" accept="image/*" capture="environment" required data-aide="Photo · 10 Mo max."></label>
      <label>Légende<input name="legende" placeholder="Avant travaux, câblage terminé…"></label>
      <p><button class="btn clair">Ajouter la photo</button></p>
    </form>
    @endif
  </div>
  <div class="carte">
    <h2>Temps passé <span class="note">— {{ fmt($total) }} h au total</span></h2>
    @if ($peutSaisir)
    <form class="ligne" method="post" action="/taches/{{ $t->id }}/temps">@csrf
      <label class="etroit">Date<input type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
      <label class="etroit">Heures<input name="heures" inputmode="decimal" placeholder="2,5" required></label>
      <label>Note<input name="note" placeholder="Ex. : câblage du 1er étage"></label><button class="btn clair">Enregistrer</button>
    </form>
    @endif
    <table style="margin-top:10px">
      @forelse ($t->temps as $x)<tr><td>{{ jour($x->date) }}</td><td>{{ $x->user->name }}</td><td>{{ $x->note }}</td><td class="n">{{ fmt($x->heures) }} h</td></tr>
      @empty <tr><td class="note">Aucun temps saisi.</td></tr>@endforelse
    </table>
  </div>
</div>
<div class="carte">
  <h2>Planification</h2>
  @if ($modifiable)
  <form method="post" action="/taches/{{ $t->id }}/details">@csrf
    <div class="champs">
      <label class="large">Titre<input name="titre" value="{{ old('titre', $t->titre) }}" required placeholder="Ex. : Pose des caméras"></label>
      <label>Phase<select name="phase_id"><option value="">—</option>@foreach ($t->projet->phases as $ph)<option value="{{ $ph->id }}" @selected($t->phase_id === $ph->id)>{{ $ph->nom }}</option>@endforeach</select></label>
      <label>Responsable<select name="responsable_id"><option value="">—</option>@foreach ($utilisateurs as $x)<option value="{{ $x->id }}" @selected($t->responsable_id === $x->id)>{{ $x->name }}</option>@endforeach</select></label>
      <label>Début<input type="date" name="debut" value="{{ $t->debut?->toDateString() }}"></label>
      <label>Échéance<input type="date" name="echeance" value="{{ $t->echeance?->toDateString() }}"></label>
      <label>Priorité<select name="priorite">@foreach (\App\Models\Tache::PRIORITES as $pr)<option @selected($t->priorite === $pr)>{{ $pr }}</option>@endforeach</select></label>
      <label class="large">Dépend de (doit être terminée avant)<select name="depend_de"><option value="">Aucune dépendance</option>
        @foreach ($t->projet->taches->where('id', '!=', $t->id) as $x)<option value="{{ $x->id }}" @selected($t->depend_de === $x->id)>{{ $x->titre }}</option>@endforeach</select></label>
    </div><p><button class="btn">Enregistrer</button></p>
  </form>
  @else
  <dl><dt>Début</dt><dd>{{ jour($t->debut) }}</dd><dt>Échéance</dt><dd>{{ jour($t->echeance) }}</dd><dt>Priorité</dt><dd>{{ $t->priorite }}</dd><dt>Dépend de</dt><dd>{{ $t->precedente?->titre ?? '—' }}</dd></dl>
  @endif
  @if ($peutSaisir)
  <h3>État</h3>
  <form class="ligne" method="post" action="/taches/{{ $t->id }}">@csrf
    <select name="statut" style="width:auto" aria-label="Statut de la tâche">@foreach (\App\Models\Tache::STATUTS as $st)<option @selected($t->statut === $st)>{{ $st }}</option>@endforeach</select><button class="btn clair">Changer l'état</button></form>
  @endif
</div>
</div>
@endsection
