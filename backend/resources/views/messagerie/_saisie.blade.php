{{-- Zone d'écriture moderne : pièces jointes (photo, document, fiche), texte qui s'agrandit, micro / envoyer.
     Variables : $conversation, $parent (id ou null), $invite, $complet (fiche + sondage : zone principale). --}}
@php
  $cle = $parent ?? 'fil';
  $ici = old('_panneau') === 'saisie' && (string) old('parent_id') === (string) $parent;
@endphp
<form method="post" action="/messagerie/{{ $conversation->id }}/messages" enctype="multipart/form-data" class="saisie-message {{ $parent ? 'compacte' : '' }}" data-saisie-message data-ajax data-cle="{{ $cle }}">
  @csrf <input type="hidden" name="_panneau" value="saisie">
  @if ($parent)<input type="hidden" name="parent_id" value="{{ $parent }}">@endif
  <div class="saisie-erreurs" data-erreurs>
    @if ($ici && $errors->any())
      <div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
  </div>
  <div class="saisie-jointes" data-jointes hidden></div>
  @if ($complet)
    <div class="saisie-fiche-ligne" data-fiche-ligne hidden>
      <span class="choix-distant saisie-fiche" data-liste="/messagerie/fiches">
        <input type="hidden" name="lien" value="">
        <input type="hidden" name="lien_titre" value="">
        <input type="search" class="choix-distant-saisie" placeholder="Chercher une fiche : client, projet, facture, tâche…" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="Joindre une fiche de l'application">
        <ul class="choix-distant-liste" role="listbox" hidden></ul>
      </span>
      <button type="button" class="saisie-btn" data-fiche-fermer aria-label="Ne pas joindre de fiche"><x-icone nom="croix" taille="16" /></button>
    </div>
  @endif
  <div class="saisie-barre">
    <div class="saisie-plus">
      <button type="button" class="saisie-btn" data-menu-pj aria-haspopup="true" aria-expanded="false" aria-label="Joindre"><x-icone nom="trombone" taille="20" /></button>
      <div class="menu-pj" role="menu" hidden>
        <label role="menuitem" for="photo-{{ $cle }}"><span class="pj-icone pj-photo"><x-icone nom="image" taille="18" /></span> Photo</label>
        <label role="menuitem" for="doc-{{ $cle }}"><span class="pj-icone pj-doc"><x-icone nom="facture" taille="18" /></span> Document</label>
        @if ($complet)
          <button type="button" role="menuitem" data-fiche-ouvrir><span class="pj-icone pj-fiche"><x-icone nom="lien" taille="18" /></span> Fiche de l'application</button>
          @if (! $conversation->estAnnonces() || \App\Support\Messagerie::estDirection(auth()->user()))
            <button type="button" role="menuitem" data-ouvrir="nouveau-sondage"><span class="pj-icone pj-sondage"><x-icone nom="sondage" taille="18" /></span> Sondage</button>
          @endif
        @endif
      </div>
      <input type="file" id="photo-{{ $cle }}" accept="image/*" class="visuellement-cache" data-brut data-pj tabindex="-1">
      <input type="file" id="doc-{{ $cle }}" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv" class="visuellement-cache" data-brut data-pj tabindex="-1">
      <input type="file" name="fichier" class="visuellement-cache" data-brut data-fichier tabindex="-1" aria-hidden="true">
      <input type="file" name="vocal" class="visuellement-cache" data-brut data-vocal-fichier tabindex="-1" aria-hidden="true">
      <input type="hidden" name="duree" value="" data-vocal-duree-champ>
    </div>
    <label class="visuellement-cache" for="texte-{{ $cle }}">Message</label>
    <textarea id="texte-{{ $cle }}" name="texte" rows="1" maxlength="5000" placeholder="{{ $invite }}" data-texte>{{ $ici ? old('texte') : '' }}</textarea>
    <div class="enregistrement" data-enregistrement hidden>
      <button type="button" class="saisie-btn" data-vocal-annuler aria-label="Annuler l'enregistrement"><x-icone nom="poubelle" taille="18" /></button>
      <span class="rec-point" aria-hidden="true"></span>
      <span class="rec-temps" data-rec-temps aria-live="polite">0:00</span>
      <span class="rec-onde" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
    </div>
    <button type="button" class="saisie-rond micro" data-micro aria-label="Enregistrer un message vocal"><x-icone nom="micro" taille="20" /></button>
    <button type="submit" class="saisie-rond envoyer" aria-label="{{ $parent ? 'Répondre' : ($conversation->estAnnonces() ? 'Publier l\'annonce' : 'Envoyer') }}"><x-icone nom="envoyer" taille="19" /></button>
  </div>
  @unless ($parent)<p class="saisie-aide">Entrée pour envoyer · Maj + Entrée pour aller à la ligne · glissez ou collez une photo</p>@endunless
</form>
