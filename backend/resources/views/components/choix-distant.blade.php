@props(['name', 'liste', 'valeur' => null, 'libelle' => null, 'placeholder' => 'Rechercher…', 'required' => false])
{{-- Champ de choix dans une longue liste : on tape quelques lettres, le serveur renvoie les 20 premiers résultats --}}
<span class="choix-distant" data-liste="/listes/{{ $liste }}">
  <input type="hidden" name="{{ $name }}" value="{{ $valeur }}">
  <input type="search" class="choix-distant-saisie" value="{{ $libelle }}" placeholder="{{ $placeholder }}" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" @if ($required) data-requis @endif>
  <ul class="choix-distant-liste" role="listbox" hidden></ul>
</span>
