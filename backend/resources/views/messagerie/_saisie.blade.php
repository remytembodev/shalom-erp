{{-- Zone d'écriture : texte, pièce jointe, fiche de l'application. Variables : $conversation, $parent (id ou null), $invite, $bouton. --}}
@php $ici = old('_panneau') === 'saisie' && (string) old('parent_id') === (string) $parent; @endphp
<form method="post" action="/messagerie/{{ $conversation->id }}/messages" enctype="multipart/form-data" class="saisie-message" data-saisie-message>
  @csrf <input type="hidden" name="_panneau" value="saisie">
  @if ($parent)<input type="hidden" name="parent_id" value="{{ $parent }}">@endif
  @if ($ici && $errors->any())
    <div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
  @endif
  <label class="visuellement-cache" for="texte-{{ $parent ?? 'fil' }}">{{ $bouton }}</label>
  <textarea id="texte-{{ $parent ?? 'fil' }}" name="texte" rows="{{ $parent ? 2 : 3 }}" maxlength="5000" placeholder="{{ $invite }}" data-entree-envoie>{{ $ici ? old('texte') : '' }}</textarea>
  <div class="saisie-pieces">
    <span class="choix-distant saisie-fiche" data-liste="/messagerie/fiches">
      <input type="hidden" name="lien" value="">
      <input type="hidden" name="lien_titre" value="">
      <input type="search" class="choix-distant-saisie" placeholder="Joindre une fiche : client, projet, facture…" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="Joindre une fiche de l'application">
      <ul class="choix-distant-liste" role="listbox" hidden></ul>
    </span>
    <label class="btn clair petit saisie-fichier"><x-icone nom="televerser" taille="16" /> <span data-nom-fichier>Joindre un fichier</span>
      <input type="file" name="fichier" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv" class="visuellement-cache" data-brut>
    </label>
    <button class="btn" type="submit">{{ $bouton }}</button>
  </div>
</form>
