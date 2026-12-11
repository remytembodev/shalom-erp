@extends('layouts.app')
@section('titre', $t->nom)
@section('fil')<a href="/prospects">Prospects et clients</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">{{ $t->nom }}</span>@endsection
@section('contenu')
@php
  $wa = preg_replace('/\D+/', '', (string) $t->telephone);
  $aFaire = $t->relances->where('fait', false)->sortBy('echeance')->values();
  $prochaine = $aFaire->first();
  $faites = $t->relances->where('fait', true)->sortByDesc('echeance')->take(5);
  $ouvertes = array_slice(\App\Models\Opportunite::ETAPES, 0, 5);
  $badgeType = $t->type === 'client' ? 'ok' : ($t->type === 'prospect' ? 'marque' : '');
@endphp

<section class="identite">
  <x-initiales :nom="$t->nom" taille="grand" />
  <div class="qui">
    <h1>{{ $t->nom }} <span class="badge {{ $badgeType }}">{{ ucfirst($t->type) }}</span></h1>
    <p>{{ collect([$t->secteur, $t->contact, 'suivi par '.($t->commercial?->name ?? 'personne'), 'créé le '.jour($t->created_at)])->filter()->implode(' · ') }}</p>
  </div>
  <div class="actions">
    @if ($t->telephone)<a class="btn clair icone-seule" href="tel:{{ $t->telephone }}" aria-label="Appeler {{ $t->contact ?: $t->nom }}" title="Appeler"><x-icone nom="telephone" taille="18" /></a>@endif
    @if (strlen($wa) >= 9)<a class="btn clair icone-seule" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" aria-label="Écrire sur WhatsApp" title="WhatsApp"><x-icone nom="message" taille="18" /></a>@endif
    @if ($t->email)<a class="btn clair icone-seule" href="mailto:{{ $t->email }}" aria-label="Écrire un e-mail" title="E-mail"><x-icone nom="courriel" taille="18" /></a>@endif
    @if ($modifiable)
      <button type="button" class="btn clair" data-ouvrir="modifier-fiche"><x-icone nom="crayon" taille="16" />Modifier</button>
      <button type="button" class="btn or" data-ouvrir="nouvelle-opportunite"><x-icone nom="plus" taille="17" trait="2.25" />Nouvelle opportunité</button>
    @endif
  </div>
</section>

<div class="trois">
  {{-- Colonne 1 : informations en lecture et documents --}}
  <div>
    <section class="carte">
      <div class="carte-tete"><h2>Informations</h2>@if ($modifiable)<button type="button" class="btn clair petit" data-ouvrir="modifier-fiche">Modifier</button>@endif</div>
      <dl class="lecture">
        <dt>Contact</dt><dd @class(['absent' => ! $t->contact])>{{ $t->contact ?: 'Non renseigné' }}</dd>
        <dt>Téléphone</dt><dd @class(['absent' => ! $t->telephone]) style="font-variant-numeric:tabular-nums">@if ($t->telephone)<a href="tel:{{ $t->telephone }}">{{ $t->telephone }}</a>@else Non renseigné @endif</dd>
        <dt>E-mail</dt><dd @class(['absent' => ! $t->email])>@if ($t->email)<a href="mailto:{{ $t->email }}">{{ $t->email }}</a>@else Non renseigné @endif</dd>
        <dt>Adresse</dt><dd @class(['absent' => ! $t->adresse])>{{ $t->adresse ?: 'Non renseignée' }}</dd>
        <dt>Secteur</dt><dd @class(['absent' => ! $t->secteur])>{{ $t->secteur ?: 'Non renseigné' }}</dd>
        <dt>Origine du contact</dt><dd @class(['absent' => ! $t->origine])>{{ $t->origine ?: 'Non renseignée' }}</dd>
        <dt>Commercial attribué</dt><dd @class(['absent' => ! $t->commercial])>{{ $t->commercial?->name ?? 'Non attribué' }}</dd>
      </dl>
    </section>
    <section class="carte">
      <h2>Documents</h2>
      @forelse ($t->documents as $d)
        <p style="margin:0 0 8px;display:flex;gap:8px;align-items:center"><x-icone nom="facture" taille="16" /><a href="/documents/{{ $d->id }}">{{ $d->nom }}</a> <span class="note">{{ jour($d->created_at) }}</span></p>
      @empty
        <p class="note" style="margin-top:0">Aucun document joint.</p>
      @endforelse
      @if ($modifiable)
      <form method="post" action="/prospects/{{ $t->id }}/documents" enctype="multipart/form-data" style="margin-top:12px">@csrf
        <label><span class="visuellement-cache">Ajouter un fichier</span><input type="file" name="fichier" required data-aide="PDF, image, Word · 10 Mo max."></label>
        <p style="margin:10px 0 0"><button class="btn clair petit">Joindre le fichier</button></p>
      </form>
      @endif
    </section>
    @if (\App\Support\EspaceClient::peutGerer(auth()->user()))
    @php $comptes = $t->comptes; @endphp
    <section class="carte" id="espace-client">
      <div class="carte-tete"><h2>Espace client</h2>@if ($comptes->where('actif', true)->count())<span class="badge ok">{{ pluriel($comptes->where('actif', true)->count(), 'accès actif(s)') }}</span>@endif</div>
      <p class="note" style="margin-top:0">Les contacts invités suivent leurs projets (étapes, photos, documents, factures) et écrivent à l'équipe dans l'application {{ \App\Support\Erp::APPLICATION }} sur leur téléphone.</p>
      @foreach ($comptes as $cc)
        <div class="compte-client">
          <div><b>{{ $cc->name }}</b> <span class="badge {{ ['Actif' => 'ok', 'Invité' => 'alerte', 'Désactivé' => ''][$cc->etat()] }}">{{ $cc->etat() }}</span>
            <span class="note">{{ $cc->email }}@if ($cc->derniere_connexion) · vu le {{ jour($cc->derniere_connexion) }}@endif</span></div>
          <div class="compte-client-actions">
            @if ($cc->actif && ! $cc->active_le)
              <form method="post" action="/comptes-clients/{{ $cc->id }}/inviter">@csrf<button class="btn clair petit">Renvoyer l'invitation</button></form>
            @endif
            <form method="post" action="/comptes-clients/{{ $cc->id }}/activer">@csrf<input type="hidden" name="actif" value="{{ $cc->actif ? 0 : 1 }}">
              <button class="btn clair petit" @if ($cc->actif) data-confirmer="{{ $cc->name }} ne pourra plus ouvrir l'espace client." data-confirmer-titre="Couper l'accès ?" data-confirmer-bouton="Couper l'accès" data-danger @endif>{{ $cc->actif ? 'Couper l\'accès' : 'Rétablir l\'accès' }}</button></form>
          </div>
        </div>
      @endforeach
      <details @if ($errors->has('email') || $errors->has('nom')) open @endif style="margin-top:12px">
        <summary class="btn clair petit"><x-icone nom="plus" taille="15" />Inviter un contact</summary>
        <form method="post" action="/prospects/{{ $t->id }}/comptes-clients" class="pile" style="margin-top:12px">@csrf
          <label>Adresse e-mail du client<input type="email" name="email" required maxlength="190" autocomplete="off" value="{{ old('email', $comptes->isEmpty() ? $t->email : '') }}"></label>
          <details @if (old('nom') || old('telephone')) open @endif><summary class="note">Nom et téléphone (facultatifs)</summary>
            <label>Nom du contact<input name="nom" maxlength="120" placeholder="{{ $t->contact ?: $t->nom }}" value="{{ old('nom') }}"></label>
            <label>Téléphone<input name="telephone" maxlength="30" value="{{ old('telephone', $comptes->isEmpty() ? $t->telephone : '') }}"></label>
          </details>
          <p class="note" style="margin:0">Le client reçoit un lien personnel, valable {{ \App\Support\EspaceClient::dureeInvitation() }}. Il installe l'application, touche le lien sur son téléphone : l'application s'ouvre sur le choix de son mot de passe, puis il se connecte. Lien expiré : il en redemande un depuis la page, ou vous le renvoyez d'ici.</p>
          <p style="margin:0"><button class="btn petit"><x-icone nom="envoyer" taille="15" />Envoyer l'invitation</button></p>
        </form>
      </details>
    </section>
    @endif
  </div>

  {{-- Colonne 2 : historique complet (Support\Historique) : échanges, courriers, devis, factures, envois par e-mail --}}
  @php
    $fil = array_key_exists(request('fil'), \App\Support\Historique::GENRES) ? request('fil') : null;
    $nombres = $historique->countBy('genre');
    $affiches = $fil ? $historique->where('genre', $fil) : $historique;
    $courrierEcrire = auth()->user()->peut('courrier', 'w');
  @endphp
  <section class="carte" id="historique">
    <div class="carte-tete"><h2>Historique</h2>
      @if ($courrierEcrire)
        <details class="deroulant">
          <summary class="btn clair petit"><x-icone nom="courriel" taille="15" />Courrier</summary>
          <div class="deroulant-panneau etroit">
            <a class="deroulant-lien" href="/courriers?nouveau=sortant&amp;tiers={{ $t->id }}"><x-icone nom="televerser" taille="16" />Courrier envoyé ou à envoyer</a>
            <a class="deroulant-lien" href="/courriers?nouveau=entrant&amp;tiers={{ $t->id }}"><x-icone nom="telecharger" taille="16" />Courrier reçu</a>
          </div>
        </details>
      @endif
    </div>
    @if ($modifiable)
      <button type="button" class="invite" data-ouvrir="noter-echange"><x-icone nom="message" taille="18" />Noter un appel, une visite, un message…</button>
    @endif
    @if ($historique->isNotEmpty())
    <nav class="vues compactes" aria-label="Filtrer l'historique">
      <a href="/prospects/{{ $t->id }}#historique" @if (! $fil) aria-current="page" @endif>Tout<span class="n">{{ $historique->count() }}</span></a>
      @foreach (\App\Support\Historique::GENRES as $cle => $libelle)
        @if ($nombres->get($cle))<a href="/prospects/{{ $t->id }}?fil={{ $cle }}#historique" @if ($fil === $cle) aria-current="page" @endif>{{ $libelle }}<span class="n">{{ $nombres->get($cle) }}</span></a>@endif
      @endforeach
    </nav>
    @endif
    @if ($affiches->isEmpty())
      <x-vide icone="message" titre="Rien dans l'historique" texte="Notez chaque appel ou visite et reliez les courriers envoyés à cette fiche : toute l'équipe saura où en est la relation." />
    @else
    <ol class="fil-activite">
      @foreach ($affiches as $e)
      <li>
        <span class="puce {{ $e['genre'] }}"><x-icone :nom="$e['icone']" taille="16" /></span>
        <span class="corps">
          <span>@if ($e['lien'])<a href="{{ $e['lien'] }}"><b>{{ $e['titre'] }}</b></a>@else<b>{{ $e['titre'] }}</b>@endif
            @if ($e['badge']) <span class="badge {{ $e['ton'] }}">{{ $e['badge'] }}</span>@endif</span>
          @if ($e['texte'])<p>{{ $e['texte'] }}</p>@endif
          <small>{{ jour($e['date']) }}@if ($e['detail']) · {{ $e['detail'] }}@endif</small>
        </span>
        @if ($modifiable && $e['interaction'] && $e['interaction']->modifiablePar(auth()->user()))
          <button type="button" class="btn-icone echange-modifier" data-ouvrir="echange-{{ $e['interaction']->id }}" aria-label="Modifier l'échange du {{ jour($e['date']) }}" title="Modifier"><x-icone nom="crayon" taille="16" /></button>
        @endif
      </li>
      @endforeach
    </ol>
    @endif
  </section>

  {{-- Colonne 3 : ce qu'il faut faire --}}
  <div>
    <section @class(['carte', 'urgente' => $prochaine?->enRetard()])>
      @if ($prochaine)
        @php $retard = $prochaine->enRetard(); @endphp
        <span class="surtitre {{ $retard ? 'danger' : 'alerte' }}"><x-icone nom="horloge" taille="14" trait="2" />Prochaine action · {{ $retard ? 'en retard de '.(int) abs($prochaine->echeance->diffInDays(today())).' j' : ($prochaine->echeance->isToday() ? "aujourd'hui" : jour($prochaine->echeance)) }}</span>
        <p style="margin:8px 0 12px;font-weight:600;font-size:1rem">{{ $prochaine->libelle }}</p>
        @if ($modifiable)
        <div class="actions">
          <form method="post" action="/relances/{{ $prochaine->id }}/fait" style="flex:1;margin:0">@csrf<button class="btn clair" style="width:100%"><x-icone nom="coche" taille="16" trait="2.25" />Fait</button></form>
          <button type="button" class="btn clair" style="flex:1" data-ouvrir="planifier">Planifier la suivante</button>
        </div>
        @endif
        @if ($aFaire->count() > 1)
          <h3>Ensuite</h3>
          @foreach ($aFaire->slice(1) as $x)
            <form method="post" action="/relances/{{ $x->id }}/fait" style="display:flex;gap:8px;align-items:center;margin:0 0 8px">@csrf
              <span style="flex-grow:1">{{ $x->libelle }} <span class="note">· {{ jour($x->echeance) }}</span></span>
              @if ($modifiable)<button class="btn clair petit">Fait</button>@endif
            </form>
          @endforeach
        @endif
      @else
        <span class="surtitre alerte"><x-icone nom="alerte" taille="14" trait="2" />Aucune prochaine action</span>
        @if ($modifiable)<button type="button" class="btn clair" data-ouvrir="planifier"><x-icone nom="plus" taille="16" />Planifier une relance</button>@endif
      @endif
      @if ($faites->isNotEmpty())
        <details style="margin-top:14px"><summary>Relances faites ({{ $faites->count() }})</summary>
          @foreach ($faites as $x)<p class="note" style="margin:0 0 6px"><span class="badge ok">Fait</span> {{ jour($x->echeance) }} — {{ $x->libelle }} ({{ $x->user?->name }})</p>@endforeach
        </details>
      @endif
    </section>

    <section class="carte">
      <div class="carte-tete"><h2>Opportunités</h2>@if ($modifiable)<button type="button" class="btn clair petit" data-ouvrir="nouvelle-opportunite"><x-icone nom="plus" taille="15" />Ajouter</button>@endif</div>
      @forelse ($t->opportunites as $o)
        @php $pos = array_search($o->etape, $ouvertes, true); @endphp
        <div class="opp">
          <a href="/opportunites/{{ $o->id }}">{{ $o->titre }}</a>
          <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;margin-top:4px"><span class="montant">{{ fmt($o->montant, $o->devise) }}</span><span class="note">probabilité {{ $o->probabilite }} %</span></div>
          @if ($pos !== false)
            <ol class="jauge-etapes" aria-label="Étape : {{ $o->etape }}, {{ $pos + 1 }} sur 5">@foreach ($ouvertes as $k => $e)<li title="{{ $e }}" class="{{ $k < $pos ? 'fait' : ($k === $pos ? 'ici' : '') }}"></li>@endforeach</ol>
            <span class="note">Étape : {{ $o->etape }}@if ($o->date_prevue) · conclusion prévue le {{ jour($o->date_prevue) }}@endif</span>
          @else
            <div style="margin-top:6px"><span class="badge {{ $o->etape === 'Gagné' ? 'ok' : 'danger' }}">{{ $o->etape }}</span></div>
          @endif
        </div>
      @empty
        <p class="note" style="margin:0">Aucune opportunité pour l'instant.</p>
      @endforelse
    </section>
  </div>
</div>

@if ($modifiable)
<x-panneau id="modifier-fiche" titre="Modifier la fiche">
  <form method="post" action="/prospects/{{ $t->id }}">@csrf<input type="hidden" name="_panneau" value="modifier-fiche">
    <div class="champs-panneau">@include('prospects._champs')</div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Mettre à jour</button></div>
  </form>
</x-panneau>

<x-panneau id="nouvelle-opportunite" titre="Nouvelle opportunité">
  <form method="post" action="/opportunites">@csrf<input type="hidden" name="_panneau" value="nouvelle-opportunite"><input type="hidden" name="tiers_id" value="{{ $t->id }}">
    <div class="champs-panneau">
      <label>Intitulé<input name="titre" value="{{ old('titre') }}" placeholder="Installation de 8 caméras" required></label>
      <label>Service demandé<input name="service" value="{{ old('service') }}" placeholder="Ex. : Installation de caméras"></label>
      <div class="champs">
        <label>Montant estimé<input name="montant" value="{{ old('montant') }}" inputmode="decimal" required placeholder="0,00"></label>
        <label>Devise<select name="devise"><option>USD</option><option @selected(old('devise') === 'CDF')>CDF</option></select></label>
        <label>Probabilité (%)<input type="number" name="probabilite" value="{{ old('probabilite', 50) }}" min="0" max="100" required></label>
        <label>Conclusion prévue<input type="date" name="date_prevue" value="{{ old('date_prevue') }}"></label>
      </div>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer l'opportunité</button></div>
  </form>
</x-panneau>

{{-- Correction d'un échange : son auteur, ou l'administrateur ; l'ancien texte reste au journal d'audit --}}
@if ($modifiable)
@foreach ($t->interactions as $i)
@continue(! $i->modifiablePar(auth()->user()))
@php $retour = old('_panneau') === 'echange-'.$i->id; @endphp
<x-panneau id="echange-{{ $i->id }}" titre="Modifier l'échange">
  <form method="post" action="/interactions/{{ $i->id }}">@csrf<input type="hidden" name="_panneau" value="echange-{{ $i->id }}">
    <div class="champs-panneau">
      <fieldset class="choix-segment"><legend>Type d'échange</legend>
        @foreach (\App\Models\Interaction::TYPES as $ty)
          <label><input type="radio" name="type" value="{{ $ty }}" @checked(($retour ? old('type') : $i->type) === $ty)><span>{{ $ty }}</span></label>
        @endforeach
      </fieldset>
      <label>Date<input type="date" name="date" value="{{ $retour ? old('date') : $i->date->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
      <label>Compte rendu<textarea name="compte_rendu" rows="6" required>{{ $retour ? old('compte_rendu') : $i->compte_rendu }}</textarea></label>
      <p class="note" style="margin:0">Saisi par {{ $i->user?->name ?? 'un ancien compte' }}. L'ancien texte reste consultable dans le journal d'audit.</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer les modifications</button></div>
  </form>
</x-panneau>
@endforeach
@endif

<x-panneau id="noter-echange" titre="Noter un échange">
  <form method="post" action="/prospects/{{ $t->id }}/interactions">@csrf<input type="hidden" name="_panneau" value="noter-echange">
    <div class="champs-panneau">
      <fieldset class="choix-segment"><legend>Type d'échange</legend>
        @foreach (\App\Models\Interaction::TYPES as $k => $ty)
          <label><input type="radio" name="type" value="{{ $ty }}" @checked(old('type', 'Appel') === $ty)><span>{{ $ty }}</span></label>
        @endforeach
      </fieldset>
      <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" data-raccourcis required></label>
      <label>Compte rendu<textarea name="compte_rendu" rows="6" placeholder="Ce qui a été dit, ce que le client attend, la suite prévue…" required>{{ old('compte_rendu') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer l'échange</button></div>
  </form>
</x-panneau>

<x-panneau id="planifier" titre="Planifier une relance">
  <form method="post" action="/prospects/{{ $t->id }}/relances">@csrf<input type="hidden" name="_panneau" value="planifier">
    <div class="champs-panneau">
      <label>Prochaine action<input name="libelle" value="{{ old('libelle') }}" placeholder="Rappeler pour le devis" required></label>
      <label>Date<input type="date" name="echeance" value="{{ old('echeance', today()->addDays(3)->toDateString()) }}" min="{{ today()->toDateString() }}" data-raccourcis="futur" required></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Planifier</button></div>
  </form>
</x-panneau>
@endif
@endsection
