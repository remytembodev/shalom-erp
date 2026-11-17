{{-- État vide d'une liste : icône, titre, texte et action facultative (<x-vide>). --}}
@props(['icone' => 'boite', 'titre', 'texte' => null])
<div class="vide">
  <span class="vide-icone"><x-icone :nom="$icone" taille="26" /></span>
  <p class="vide-titre">{{ $titre }}</p>
  @if ($texte)<p class="vide-texte">{{ $texte }}</p>@endif
  {{ $slot }}
</div>
