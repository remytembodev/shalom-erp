@php
  // Formulaire d'enregistrement, dans un panneau latéral. $origine : courrier reçu auquel on répond (facultatif).
  $origine = $origine ?? null;
  $entrant = $sens === 'entrant';
  $ancien = old('_panneau') === $id;
  $val = fn ($cle, $defaut = null) => $ancien ? old($cle, $defaut) : $defaut;
@endphp
<x-panneau :id="$id" :titre="$origine ? 'Répondre au courrier '.$origine->numero : ($entrant ? 'Enregistrer un courrier reçu' : 'Enregistrer un courrier envoyé')">
  <form method="post" action="/courriers" enctype="multipart/form-data">@csrf
    <input type="hidden" name="_panneau" value="{{ $id }}"><input type="hidden" name="sens" value="{{ $sens }}">
    @if ($origine)<input type="hidden" name="reponse_a" value="{{ $origine->id }}">@endif
    <div class="champs-panneau">
      <div class="champs">
        <label>{{ $entrant ? 'Reçu le' : 'Envoyé le' }}<input type="date" name="date" value="{{ $val('date', today()->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}" data-raccourcis required></label>
        <label>Type<select name="type">@foreach (\App\Models\Courrier::TYPES as $t)<option @selected($val('type', 'Lettre') === $t)>{{ $t }}</option>@endforeach</select></label>
      </div>
      <label>{{ $entrant ? 'Expéditeur (fiche existante)' : 'Destinataire (fiche existante)' }}
        <select name="tiers_id"><option value="">— Aucune fiche, saisir le nom ci-dessous —</option>@foreach ($tiersListe as $t)<option value="{{ $t->id }}" @selected($val('tiers_id', $origine?->tiers_id) == $t->id)>{{ $t->nom }}</option>@endforeach</select></label>
      <label>{{ $entrant ? "ou nom de l'expéditeur" : 'ou nom du destinataire' }}<input name="correspondant" value="{{ $val('correspondant', $origine && ! $origine->tiers_id ? $origine->correspondant : null) }}" placeholder="Ex. : Mairie de Matadi, Direction générale des impôts"></label>
      <label>Objet<input name="objet" value="{{ $val('objet', $origine ? 'Réponse : '.$origine->objet : null) }}" required placeholder="{{ $entrant ? "Demande de devis pour l'installation de caméras" : 'Envoi de notre offre technique et financière' }}"></label>
      <div class="champs">
        <label>{{ $entrant ? 'Référence du courrier' : 'Notre référence' }}<input name="reference_externe" value="{{ $val('reference_externe') }}" placeholder="N° porté sur le courrier"></label>
        <label>Date du document<input type="date" name="date_document" value="{{ $val('date_document') }}"></label>
        <label>Mode<select name="mode"><option value="">—</option>@foreach (\App\Models\Courrier::MODES as $m)<option @selected($val('mode') === $m)>{{ $m }}</option>@endforeach</select></label>
        <label>Statut<select name="statut">@foreach (\App\Models\Courrier::STATUTS[$sens] as $s)<option @selected($val('statut', $entrant ? 'À traiter' : 'Envoyé') === $s)>{{ $s }}</option>@endforeach</select></label>
      </div>
      @if ($entrant)
      <fieldset class="choix-segment"><legend>Priorité</legend>
        @foreach (\App\Models\Courrier::PRIORITES as $p)<label><input type="radio" name="priorite" value="{{ $p }}" @checked($val('priorite', 'Normale') === $p)><span>{{ $p }}</span></label>@endforeach
      </fieldset>
      <div class="champs">
        <label>Confier à<select name="affecte_a"><option value="">Personne pour l'instant</option>@foreach ($utilisateurs as $x)<option value="{{ $x->id }}" @selected($val('affecte_a') == $x->id)>{{ $x->name }} ({{ $x->libelleRole() }})</option>@endforeach</select></label>
        <label>Réponse attendue avant le<input type="date" name="echeance" value="{{ $val('echeance') }}" min="{{ today()->toDateString() }}" data-raccourcis="futur"></label>
      </div>
      <label>Consigne pour le responsable<textarea name="instruction" rows="2" placeholder="Ex. : préparer un devis et me le soumettre">{{ $val('instruction') }}</textarea></label>
      @endif
      <label>Projet concerné<select name="projet_id"><option value="">—</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected($val('projet_id', $origine?->projet_id) == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
      <label>{{ $entrant ? 'Copie scannée ou photo' : 'Copie du courrier envoyé' }}<input type="file" name="fichier" accept=".pdf,image/*,.doc,.docx" data-aide="PDF, photo ou Word · 10 Mo max."></label>
      <label style="display:flex;align-items:center;font-weight:400"><input type="checkbox" name="confidentiel" value="1" @checked($val('confidentiel'))>Confidentiel : visible seulement par la direction et les personnes concernées</label>
      <label>Notes<textarea name="notes" rows="2">{{ $val('notes') }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">{{ $origine ? 'Enregistrer la réponse' : 'Enregistrer' }}</button></div>
  </form>
</x-panneau>
