{{-- Fiche d'un courrier : copie, circuit d'annotations, traitement, réponses. CourrierController::show ($c). --}}
@extends('layouts.app')
@section('titre', $c->numero)
@section('fil')<a href="/courriers">Courrier</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $c->numero }}</span>@endsection
@section('contenu')
@php
  $u = auth()->user();
  $ecrire = $u->peut('courrier', 'w');
  $traiter = $c->traitablePar($u);
  $annoter = $c->annotablePar($u);
  $reaffecter = $c->reaffectablePar($u);
  $modifier = $ecrire && $c->visiblePar($u);
  $entrant = $c->sens === 'entrant';
  $tonStatut = ['À traiter' => 'alerte', 'En cours' => 'marque', 'Traité' => 'ok', 'Classé' => '', 'À envoyer' => 'alerte', 'Envoyé' => 'ok'];
  $statuts = \App\Models\Courrier::STATUTS[$c->sens];
  $suivant = ['À traiter' => 'En cours', 'En cours' => 'Traité', 'Traité' => 'Classé', 'À envoyer' => 'Envoyé', 'Envoyé' => 'Classé'][$c->statut] ?? null;
  $iconeEtape = ['annotation' => 'crayon', 'imputation' => 'utilisateur', 'transfert' => 'transfert', 'statut' => 'coche'];
@endphp

<section class="identite">
  <span class="initiales grand sens-courrier {{ $c->sens }}"><x-icone :nom="$entrant ? 'telecharger' : 'televerser'" taille="24" /></span>
  <div class="qui">
    <h1>{{ $c->numero }} <span class="badge {{ $tonStatut[$c->statut] ?? '' }}">{{ $c->statut }}</span>
      @if ($c->priorite === 'Urgente')<span class="badge danger">Urgent</span>@endif
      @if ($c->confidentiel)<span class="badge"><x-icone nom="cadenas" taille="12" /> Confidentiel</span>@endif</h1>
    <p>{{ $entrant ? 'Reçu' : 'Envoyé' }} le {{ jour($c->date) }} · {{ $entrant ? 'de' : 'à' }} {{ $c->nomCorrespondant() }} · {{ $c->type }}</p>
  </div>
  <div class="actions">
    @if ($c->fichier)<a class="btn clair" href="/courriers/{{ $c->id }}/fichier" target="_blank"><x-icone nom="oeil" taille="17" />Voir la copie</a>@endif
    @if ($modifier)<button type="button" class="btn clair" data-ouvrir="modifier"><x-icone nom="crayon" taille="17" />Modifier</button>@endif
    @if ($traiter && $suivant)
      <form method="post" action="/courriers/{{ $c->id }}" style="margin:0">@csrf
        <input type="hidden" name="statut" value="{{ $suivant }}"><input type="hidden" name="notes" value="{{ $c->notes }}">
        @if ($ecrire)<input type="hidden" name="echeance" value="{{ $c->echeance?->toDateString() }}"><input type="hidden" name="priorite" value="{{ $c->priorite }}">@if ($c->confidentiel)<input type="hidden" name="confidentiel" value="1">@endif @endif
        <button class="btn clair"><x-icone nom="coche" taille="17" />Marquer « {{ $suivant }} »</button>
      </form>
    @endif
    @if ($reaffecter)<button type="button" class="btn {{ $ecrire && $entrant ? 'clair' : 'or' }}" data-ouvrir="annoter"><x-icone nom="crayon" taille="17" />{{ $annoter ? 'Annoter / réaffecter' : 'Réaffecter' }}</button>@endif
    @if ($ecrire)<button type="button" class="btn or" data-ouvrir="repondre"><x-icone nom="courriel" taille="17" />{{ $entrant ? 'Répondre' : 'Enregistrer la réponse reçue' }}</button>@endif
  </div>
</section>

<div class="trois">
  <section class="carte">
    <h2>Le courrier</h2>
    <dl class="lecture">
      <dt>Objet</dt><dd><b>{{ $c->objet }}</b></dd>
      <dt>{{ $entrant ? 'Expéditeur' : 'Destinataire' }}</dt><dd>@if ($c->tiers)@if ($c->tiers->visiblePar($u))<a href="/prospects/{{ $c->tiers_id }}">{{ $c->tiers->nom }}</a>@else{{ $c->tiers->nom }}@endif @else{{ $c->correspondant ?: '—' }}@endif</dd>
      <dt>{{ $entrant ? 'Référence du courrier' : 'Notre référence' }}</dt><dd @class(['absent' => ! $c->reference_externe])>{{ $c->reference_externe ?: 'Non renseignée' }}</dd>
      <dt>Date du document</dt><dd @class(['absent' => ! $c->date_document])>{{ $c->date_document ? jour($c->date_document) : 'Non renseignée' }}</dd>
      <dt>Mode</dt><dd @class(['absent' => ! $c->mode])>{{ $c->mode ?: 'Non renseigné' }}</dd>
      <dt>Projet</dt><dd @class(['absent' => ! $c->projet])>@if ($c->projet)<a href="/projets/{{ $c->projet_id }}">{{ $c->projet->nom }}</a>@else Aucun @endif</dd>
      <dt>Enregistré par</dt><dd>{{ $c->auteur?->name ?? '—' }} · {{ jour($c->created_at) }}</dd>
    </dl>
    <h3>Copie du courrier</h3>
    @if ($c->fichier)
      <p style="margin:0 0 10px;display:flex;gap:8px;align-items:center"><x-icone nom="facture" taille="16" /><a href="/courriers/{{ $c->id }}/fichier" target="_blank">{{ $c->fichier_nom ?? 'Ouvrir la copie' }}</a></p>
    @else
      <p class="note" style="margin-top:0">Aucune copie jointe.</p>
    @endif
    @if ($traiter)
    <form method="post" action="/courriers/{{ $c->id }}/fichier" enctype="multipart/form-data">@csrf
      <label><span class="visuellement-cache">{{ $c->fichier ? 'Remplacer la copie' : 'Joindre une copie' }}</span><input type="file" name="fichier" accept=".pdf,image/*,.doc,.docx" required data-aide="PDF, photo ou Word · 10 Mo max."></label>
      <p style="margin:10px 0 0"><button class="btn clair petit">{{ $c->fichier ? 'Remplacer la copie' : 'Joindre la copie' }}</button></p>
    </form>
    @endif
  </section>

  <section class="carte">
    <div class="carte-tete"><h2>Traitement</h2>@if ($traiter)<button type="button" class="btn clair petit" data-ouvrir="suivi">Modifier</button>@endif</div>
    <dl class="lecture">
      <dt>Service</dt><dd @class(['absent' => ! $c->departement])>{{ $c->departement?->nom ?? 'Aucun service en particulier' }}@if ($c->departement?->responsable)<span class="note"> · chef : {{ $c->departement->responsable->name }}</span>@endif</dd>
      <dt>Responsable</dt><dd @class(['absent' => ! $c->responsable])>@if ($c->responsable)<span class="cellule-nom" style="min-width:0"><x-initiales :nom="$c->responsable->name" />{{ $c->responsable->name }}</span>@else Personne @endif</dd>
      @if ($entrant)
      <dt>Réponse attendue</dt>
      <dd @class(['absent' => ! $c->echeance])>@if ($c->echeance){{ jour($c->echeance) }} @if ($c->enRetard())<span class="badge danger">En retard</span>@endif @else Pas de délai @endif</dd>
      @endif
      <dt>Dernière annotation</dt><dd @class(['absent' => ! $c->instruction]) style="white-space:pre-line">{{ $c->instruction ?: 'Aucune' }}</dd>
      <dt>Notes de suivi</dt><dd @class(['absent' => ! $c->notes]) style="white-space:pre-line">{{ $c->notes ?: 'Aucune' }}</dd>
      @if ($c->traite_le)<dt>{{ $entrant ? 'Traité le' : 'Clôturé le' }}</dt><dd>{{ jour($c->traite_le) }}</dd>@endif
    </dl>
    <ol class="jauge-etapes" style="grid-template-columns: repeat({{ count($statuts) }}, minmax(0, 1fr))" aria-label="Étape : {{ $c->statut }}">
      @php $pos = array_search($c->statut, $statuts, true); @endphp
      @foreach ($statuts as $k => $s)<li title="{{ $s }}" class="{{ $k < $pos ? 'fait' : ($k === $pos ? 'ici' : '') }}"></li>@endforeach
    </ol>
    <span class="note">{{ implode(' → ', $statuts) }}</span>
  </section>

  <div>
    <section class="carte">
      <div class="carte-tete"><h2>Circuit du courrier</h2>@if ($reaffecter)<button type="button" class="btn clair petit" data-ouvrir="annoter">{{ $annoter ? 'Annoter' : 'Réaffecter' }}</button>@endif</div>
      <ol class="fil-activite">
        <li>
          <span class="puce"><x-icone :nom="$entrant ? 'telecharger' : 'televerser'" taille="16" /></span>
          <span class="corps"><span><b>{{ $entrant ? 'Enregistré à l\'arrivée' : 'Enregistré au départ' }}</b></span><small>{{ jour($c->created_at) }} · {{ $c->auteur?->name ?? '—' }}</small></span>
        </li>
        @foreach ($c->annotations as $a)
        <li>
          <span class="puce {{ $a->type }}"><x-icone :nom="$iconeEtape[$a->type] ?? 'crayon'" taille="16" /></span>
          <span class="corps">
            <span>
              @switch($a->type)
                @case('transfert') <b>Transmis au service {{ $a->departement?->nom ?? '—' }}</b>@if ($a->destinataire) · à {{ $a->destinataire->name }}@endif @break
                @case('imputation') <b>Confié à {{ $a->destinataire?->name ?? 'personne' }}</b> @break
                @case('statut') <b>Passé à « {{ $a->statut }} »</b> @break
                @case('modification') <b>Informations modifiées</b> @break
                @default <b>Annotation</b>
              @endswitch
            </span>
            @if ($a->mentions)<span class="mentions">@foreach (explode(' · ', $a->mentions) as $m)<span class="badge {{ in_array($m, ['Urgent', 'Me voir'], true) ? 'danger' : 'marque' }}">{{ $m }}</span>@endforeach</span>@endif
            @if ($a->texte)<p>{{ $a->texte }}</p>@endif
            <small>{{ $a->created_at->format('d/m/Y à H:i') }} · {{ $a->auteur?->name ?? '—' }}@if ($a->auteur) ({{ $a->auteur->libelleRole() }})@endif</small>
          </span>
        </li>
        @endforeach
      </ol>
    </section>

    <section class="carte">
      <h2>Courriers liés</h2>
      @if ($c->origine)
        <p class="surtitre">En réponse à</p>
        <p style="margin:6px 0 14px"><a href="/courriers/{{ $c->origine->id }}"><b>{{ $c->origine->numero }}</b></a> · {{ $c->origine->objet }}<br><span class="note">reçu le {{ jour($c->origine->date) }}</span></p>
      @endif
      @forelse ($c->reponses as $rep)
        @if ($loop->first)<p class="surtitre">{{ $entrant ? 'Réponses envoyées' : 'Réponses reçues' }}</p>@endif
        <p style="margin:6px 0 10px"><a href="/courriers/{{ $rep->id }}"><b>{{ $rep->numero }}</b></a> · {{ $rep->objet }}<br><span class="note">{{ $entrant ? 'envoyée' : 'reçue' }} le {{ jour($rep->date) }} · {{ $rep->statut }}</span></p>
      @empty
        @unless ($c->origine)<p class="note" style="margin:0">{{ $entrant ? 'La réponse que vous enregistrerez sera reliée ici, et ce courrier passera en « Traité ».' : 'Quand le destinataire répondra, enregistrez sa réponse ici : elle sera reliée à ce courrier.' }}</p>@endunless
      @endforelse
    </section>
  </div>
</div>

@if ($reaffecter)
<x-panneau id="annoter" :titre="($annoter ? 'Annoter / réaffecter' : 'Réaffecter').' · '.$c->numero">
  <form method="post" action="/courriers/{{ $c->id }}/annoter">@csrf<input type="hidden" name="_panneau" value="annoter">
    <div class="champs-panneau">
      @if ($annoter)
      <fieldset class="mentions-choix"><legend>Mentions</legend>
        @foreach (\App\Models\CourrierAnnotation::MENTIONS as $m)
          <label><input type="checkbox" name="mentions[]" value="{{ $m }}" @checked(in_array($m, old('mentions', []), true))><span>{{ $m }}</span></label>
        @endforeach
      </fieldset>
      <label>Annotation<textarea name="texte" rows="4" placeholder="Ex. : Préparer une offre et me la soumettre avant vendredi.">{{ old('texte') }}</textarea></label>
      @endif
      <h3 style="margin:4px 0 -4px">{{ $annoter ? 'Réaffecter (facultatif)' : 'Réaffecter' }}</h3>
      @include('courriers._orientation', ['prefixe' => 'annoter', 'serviceChoisi' => old('departement_id', $c->departement_id), 'personneChoisie' => old('affecte_a', $c->affecte_a)])
      @if ($entrant)<label>Nouvelle date limite de réponse<input type="date" name="echeance" value="{{ old('echeance') }}" min="{{ today()->toDateString() }}" data-raccourcis="futur"></label>@endif
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif

@if ($traiter)
<x-panneau id="suivi" titre="Suivi du courrier {{ $c->numero }}">
  <form method="post" action="/courriers/{{ $c->id }}">@csrf<input type="hidden" name="_panneau" value="suivi">
    <div class="champs-panneau">
      <fieldset class="choix-segment"><legend>Statut</legend>
        @foreach ($statuts as $s)<label><input type="radio" name="statut" value="{{ $s }}" @checked(old('statut', $c->statut) === $s)><span>{{ $s }}</span></label>@endforeach
      </fieldset>
      @if ($ecrire)
      <div class="champs">
        <label>Priorité<select name="priorite">@foreach (\App\Models\Courrier::PRIORITES as $p)<option @selected(old('priorite', $c->priorite) === $p)>{{ $p }}</option>@endforeach</select></label>
        @if ($entrant)<label>Réponse attendue avant le<input type="date" name="echeance" value="{{ old('echeance', $c->echeance?->toDateString()) }}"></label>@endif
      </div>
      <label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="confidentiel" value="1" @checked(old('confidentiel', $c->confidentiel))>Confidentiel</label>
      @endif
      <label>Notes de suivi<textarea name="notes" rows="5" placeholder="Ce qui a été fait, où en est le dossier…">{{ old('notes', $c->notes) }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif
@if ($modifier)
{{-- Correction des informations saisies à l'enregistrement (le numéro et le sens ne changent pas ; la modification est inscrite dans le circuit) --}}
@php $ancien = old('_panneau') === 'modifier'; $v = fn ($cle, $actuel) => $ancien ? old($cle) : $actuel; @endphp
<x-panneau id="modifier" titre="Modifier le courrier {{ $c->numero }}">
  <form method="post" action="/courriers/{{ $c->id }}/modifier">@csrf<input type="hidden" name="_panneau" value="modifier">
    <div class="champs-panneau">
      <div class="champs">
        <label>{{ $entrant ? 'Reçu le' : 'Envoyé le' }}<input type="date" name="date" value="{{ $v('date', $c->date->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}" required></label>
        <label>Type<select name="type">@foreach (\App\Models\Courrier::TYPES as $t)<option @selected($v('type', $c->type) === $t)>{{ $t }}</option>@endforeach</select></label>
      </div>
      @php $tiersChoisi = $v('tiers_id', $c->tiers_id); @endphp
      <label>{{ $entrant ? 'Expéditeur (fiche existante)' : 'Destinataire (fiche existante)' }}
        <x-choix-distant name="tiers_id" liste="tiers" :valeur="$tiersChoisi" :libelle="$tiersChoisi ? \App\Models\Tiers::find($tiersChoisi)?->nom : null" placeholder="Tapez le nom d'un client ou d'un fournisseur" /></label>
      <label>{{ $entrant ? "ou nom de l'expéditeur" : 'ou nom du destinataire' }}<input name="correspondant" value="{{ $v('correspondant', $c->correspondant) }}"></label>
      <label>Objet<input name="objet" value="{{ $v('objet', $c->objet) }}" required></label>
      <div class="champs">
        <label>{{ $entrant ? 'Référence du courrier' : 'Notre référence' }}<input name="reference_externe" value="{{ $v('reference_externe', $c->reference_externe) }}"></label>
        <label>Date du document<input type="date" name="date_document" value="{{ $v('date_document', $c->date_document?->toDateString()) }}"></label>
        <label>Mode<select name="mode"><option value="">—</option>@foreach (\App\Models\Courrier::MODES as $m)<option @selected($v('mode', $c->mode) === $m)>{{ $m }}</option>@endforeach</select></label>
        <label>Projet concerné<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected($v('projet_id', $c->projet_id) == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
      </div>
      @if ($entrant)<label>Consigne<textarea name="instruction" rows="2">{{ $v('instruction', $c->instruction) }}</textarea></label>@endif
      <p class="note">Le statut, la priorité et les notes se changent dans « Suivi » ; le service et la personne, dans « Réaffecter ».</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer les modifications</button></div>
  </form>
</x-panneau>
@endif
@if ($ecrire)
  @include('courriers._formulaire', ['id' => 'repondre', 'sens' => $entrant ? 'sortant' : 'entrant', 'origine' => $c])
@endif
@endsection
