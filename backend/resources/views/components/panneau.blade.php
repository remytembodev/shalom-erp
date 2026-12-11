{{-- Panneau latéral qui s'ouvre par-dessus la page (<x-panneau id="...">), ouvert par un bouton data-ouvrir="id". --}}
@props(['id', 'titre', 'large' => false, 'ouvrir' => false])
@php
  // Panneau latéral de saisie. Il se rouvre tout seul si le formulaire qu'il contient vient d'être refusé,
  // ou s'ouvre d'emblée quand la page est appelée pour cette saisie (ouvrir).
  $ouvert = ($errors->any() && old('_panneau') === $id) || ($ouvrir && ! $errors->any());
@endphp
<dialog id="{{ $id }}" class="panneau {{ $large ? 'large' : '' }}" aria-labelledby="{{ $id }}-titre" @if ($ouvert) data-ouvert @endif>
  <div class="panneau-corps">
    <header class="panneau-tete">
      <h2 id="{{ $id }}-titre">{{ $titre }}</h2>
      <button type="button" class="btn-icone" data-fermer aria-label="Fermer"><x-icone nom="croix" /></button>
    </header>
    @if ($ouvert && $errors->any())
      <div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    {{ $slot }}
  </div>
</dialog>
