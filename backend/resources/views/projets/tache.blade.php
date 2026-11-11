@extends('layouts.app')
@section('titre', $t->titre)
@section('contenu')
@php $total = $t->temps->sum('heures'); @endphp
<div class="entete">
  <div><h1>{{ $t->titre }} <span class="badge {{ $t->statut === 'Terminé' ? 'ok' : ($t->enRetard() ? 'danger' : 'marque') }}">{{ $t->statut }}{{ $t->enRetard() ? ' · en retard' : '' }}</span></h1>
    <p><a href="/projets/{{ $t->projet_id }}">{{ $t->projet->nom }}</a>{{ $t->phase ? ' · '.$t->phase->nom : '' }} · Responsable : {{ $t->responsable?->name ?? 'non attribuée' }} · {{ jour($t->debut) }} → {{ jour($t->echeance) }}</p></div>
  <div class="actions"><a class="btn clair" href="/projets/{{ $t->projet_id }}/gantt">Gantt</a><a class="btn clair" href="/projets/{{ $t->projet_id }}">Retour au projet</a></div>
</div>
@if ($t->bloquee())<div class="message alerte">Cette tâche dépend de « <a href="/taches/{{ $t->depend_de }}">{{ $t->precedente->titre }}</a> », qui n'est pas encore terminée.</div>@endif
<div class="deux">
<div>
  <div class="carte">
    <h2>Commentaires</h2>
    @forelse ($t->commentaires as $c)
      <p style="margin:0 0 10px"><b>{{ $c->user->name }}</b> <span class="note">{{ $c->created_at->format('d/m/Y H:i') }}</span><br><span style="white-space:pre-line">{{ $c->texte }}</span></p>
    @empty <p class="note">Aucun commentaire.</p>
    @endforelse
    <form method="post" action="/taches/{{ $t->id }}/commentaires">@csrf
      <label>Ajouter un commentaire<textarea name="texte" rows="2" required></textarea></label>
      <p><button class="btn">Publier</button> <span class="note">Le responsable, le chef de projet et les participants sont prévenus par e-mail.</span></p>
    </form>
  </div>
  <div class="carte">
    <h2>Temps passé <span class="note">— {{ fmt($total) }} h au total</span></h2>
    @if ($peutSaisir)
    <form class="ligne" method="post" action="/taches/{{ $t->id }}/temps">@csrf
      <label class="etroit">Date<input type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
      <label class="etroit">Heures<input name="heures" inputmode="decimal" placeholder="2,5" required></label>
      <label>Note<input name="note"></label><button class="btn clair">Enregistrer</button>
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
      <label class="large">Titre<input name="titre" value="{{ old('titre', $t->titre) }}" required></label>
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
    <select name="statut" style="width:auto">@foreach (\App\Models\Tache::STATUTS as $st)<option @selected($t->statut === $st)>{{ $st }}</option>@endforeach</select><button class="btn clair">Changer l'état</button></form>
  @endif
</div>
</div>
@endsection
