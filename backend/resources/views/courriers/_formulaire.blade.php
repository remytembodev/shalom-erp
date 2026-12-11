{{-- Panneau d'enregistrement d'un courrier reçu ou envoyé, éventuellement en réponse à un autre ($sens, $origine).
     $tiersDefaut : fiche prospect / client déjà choisie (ouverture depuis la fiche du client) ; $ouvrir : panneau ouvert d'emblée. --}}
@php
  // Formulaire d'enregistrement, dans un panneau latéral. $origine : courrier auquel celui-ci répond (facultatif) —
  // un courrier reçu pour une réponse envoyée, un courrier envoyé pour une réponse reçue.
  $origine = $origine ?? null;
  $tiersDefaut = $tiersDefaut ?? null;
  $entrant = $sens === 'entrant';
  $ancien = old('_panneau') === $id;
  $val = fn ($cle, $defaut = null) => $ancien ? old($cle, $defaut) : $defaut;
@endphp
<x-panneau :id="$id" :ouvrir="$ouvrir ?? false" :titre="$origine ? ($entrant ? 'Réponse reçue au courrier ' : 'Répondre au courrier ').$origine->numero : ($entrant ? 'Enregistrer un courrier reçu' : 'Enregistrer un courrier envoyé')">
  <form method="post" action="/courriers" enctype="multipart/form-data">@csrf
    <input type="hidden" name="_panneau" value="{{ $id }}"><input type="hidden" name="sens" value="{{ $sens }}">
    @if ($origine)<input type="hidden" name="reponse_a" value="{{ $origine->id }}">@endif
    <div class="champs-panneau">
      @if ($entrant)
      <div class="champs">
        <label>Reçu le<input type="date" name="date" value="{{ $val('date', today()->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}" data-raccourcis required></label>
        <label>Type<select name="type">@foreach (\App\Models\Courrier::TYPES as $t)<option @selected($val('type', 'Lettre') === $t)>{{ $t }}</option>@endforeach</select></label>
      </div>
      @else
      {{-- Courrier envoyé : déjà parti (date d'envoi réelle) ou encore à envoyer (accusé de réception obligatoire) --}}
      <fieldset class="choix-segment"><legend>Ce courrier</legend>
        @foreach (['Envoyé' => 'Est déjà parti', 'À envoyer' => 'Est à envoyer'] as $s => $libelle)
          <label><input type="radio" name="statut" value="{{ $s }}" @checked($val('statut', 'Envoyé') === $s)><span>{{ $libelle }}</span></label>
        @endforeach
      </fieldset>
      <div data-quand="statut=Envoyé" class="pile">
        <label>Envoyé le<input type="date" name="date" value="{{ $val('date', today()->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}" data-raccourcis required></label>
        <label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="accuse_requis" value="1" @checked($val('accuse_requis'))>J'attends un accusé de réception du destinataire</label>
      </div>
      <div data-quand="statut=À envoyer" class="pile" hidden>
        <label>À envoyer avant le (facultatif)<input type="date" name="echeance" value="{{ $val('echeance') }}" min="{{ today()->toDateString() }}" data-raccourcis="futur"></label>
        <div class="message info" style="margin:0"><x-icone nom="info" taille="18" /><span>Un <b>accusé de réception</b> sera exigé : après l'envoi, enregistrez sur la fiche du courrier la date de réception, le nom de la personne qui l'a reçu et la décharge signée.</span></div>
      </div>
      <label>Type<select name="type">@foreach (\App\Models\Courrier::TYPES as $t)<option @selected($val('type', 'Lettre') === $t)>{{ $t }}</option>@endforeach</select></label>
      @endif
      <label>{{ $entrant ? 'Expéditeur (fiche existante)' : 'Destinataire (fiche existante)' }}
        @php $tiersChoisi = $val('tiers_id', $origine?->tiers_id ?? $tiersDefaut?->id); @endphp
        <x-choix-distant name="tiers_id" liste="tiers" :valeur="$tiersChoisi" :libelle="$tiersChoisi ? ($tiersDefaut?->id == $tiersChoisi ? $tiersDefaut->nom : \App\Models\Tiers::find($tiersChoisi)?->nom) : null" placeholder="Tapez le nom d'un prospect, d'un client ou d'un fournisseur" /></label>
      <p class="note" style="margin:-6px 0 0">Avec une fiche choisie, le courrier apparaît dans l'historique de ce prospect ou de ce client.</p>
      <label>{{ $entrant ? "ou nom de l'expéditeur" : 'ou nom du destinataire' }}<input name="correspondant" value="{{ $val('correspondant', $origine && ! $origine->tiers_id ? $origine->correspondant : null) }}" placeholder="Ex. : Mairie de Matadi, Direction générale des impôts"></label>
      <label>Objet<input name="objet" value="{{ $val('objet', $origine ? 'Réponse : '.$origine->objet : null) }}" required placeholder="{{ $entrant ? "Demande de devis pour l'installation de caméras" : 'Envoi de notre offre technique et financière' }}"></label>
      <div class="champs">
        <label>{{ $entrant ? 'Référence du courrier' : 'Notre référence' }}<input name="reference_externe" value="{{ $val('reference_externe') }}" placeholder="N° porté sur le courrier"></label>
        <label>Date du document<input type="date" name="date_document" value="{{ $val('date_document') }}"></label>
        <label>Mode<select name="mode"><option value="">—</option>@foreach (\App\Models\Courrier::MODES as $m)<option @selected($val('mode') === $m)>{{ $m }}</option>@endforeach</select></label>
        @if ($entrant)<label>Statut<select name="statut">@foreach (\App\Models\Courrier::STATUTS[$sens] as $s)<option @selected($val('statut', 'À traiter') === $s)>{{ $s }}</option>@endforeach</select></label>@endif
      </div>
      @if ($entrant)
      <fieldset class="choix-segment"><legend>Priorité</legend>
        @foreach (\App\Models\Courrier::PRIORITES as $p)<label><input type="radio" name="priorite" value="{{ $p }}" @checked($val('priorite', 'Normale') === $p)><span>{{ $p }}</span></label>@endforeach
      </fieldset>
      @include('courriers._orientation', ['prefixe' => $id, 'serviceChoisi' => $val('departement_id'), 'personneChoisie' => $val('affecte_a')])
      <label>Réponse attendue avant le<input type="date" name="echeance" value="{{ $val('echeance') }}" min="{{ today()->toDateString() }}" data-raccourcis="futur"></label>
      <label>Consigne<textarea name="instruction" rows="2" placeholder="Ex. : préparer un devis et le soumettre à la direction">{{ $val('instruction') }}</textarea></label>
      @endif
      <label>Projet concerné<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected($val('projet_id', $origine?->projet_id) == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
      <label>{{ $entrant ? 'Copie scannée ou photo' : 'Copie du courrier envoyé' }}<input type="file" name="fichier" accept=".pdf,image/*,.doc,.docx" data-aide="PDF, photo ou Word · 10 Mo max."></label>
      <label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="confidentiel" value="1" @checked($val('confidentiel'))>Confidentiel</label>
      <label>Notes<textarea name="notes" rows="2" placeholder="Informations utiles pour le suivi">{{ $val('notes') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">{{ $origine ? 'Enregistrer la réponse' : 'Enregistrer' }}</button></div>
  </form>
</x-panneau>
