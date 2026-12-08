{{-- Matrice des droits (profil × module : niveau et portée). AdminController ; reçoit la matrice effective et les valeurs par défaut. --}}
@extends('layouts.app')
@section('titre', "Droits d'accès")
@section('fil')<a href="/admin">Administration</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Droits d'accès</span>@endsection
@section('contenu')
@php
  use App\Support\Permissions as P;
  $roles = array_diff_key(\App\Models\User::ROLES, ['admin' => 1]);
  $choix = ['niveaux' => ['aucun', 'lecture', 'ecriture'], 'lecture' => ['aucun', 'lecture'], 'oui' => ['aucun', 'oui']];
  $libNiveau = ['aucun' => 'Aucun accès', 'lecture' => 'Lecture', 'ecriture' => 'Modification', 'oui' => 'Autorisé'];
  $nombre = fn ($role) => \App\Models\User::where('role', $role)->where('actif', true)->count();
@endphp
<div class="entete">
  <div><h1>Droits d'accès</h1><p>Chaque profil ne voit que ce qui sert à son travail. Les changements s'appliquent dès l'enregistrement, aussi dans l'application mobile.</p></div>
  @if (\App\Support\Permissions::aUnePrecedente())
  {{-- Retour à la matrice d'avant le dernier enregistrement ou la dernière réinitialisation (aller-retour possible) --}}
  <form method="post" action="/admin/droits/precedents" data-confirmer="Les droits reviennent à leur version d'avant le dernier changement." data-confirmer-titre="Annuler le dernier changement des droits ?" data-confirmer-bouton="Revenir">@csrf
    <button class="btn clair">Annuler le dernier changement</button>
  </form>
  @endif
  @if ($modifie)
  <form method="post" action="/admin/droits/reinitialiser" data-confirmer="Tous les droits reviendront aux valeurs recommandées. Vous pourrez revenir à la version actuelle avec « Annuler le dernier changement »." data-confirmer-titre="Revenir aux droits par défaut ?" data-confirmer-bouton="Réinitialiser" data-danger>@csrf
    <button class="btn clair">Revenir aux valeurs par défaut</button>
  </form>
  @endif
</div>

<div class="message alerte" role="note" style="margin-bottom:20px"><x-icone nom="info" taille="18" /><span>
  <b>Portée</b> : « Ses dossiers » limite aux fiches et projets dont la personne a la charge (pour les prospects : aussi ceux qui ne sont encore attribués à personne).
  « Son service » ouvre aux dossiers des membres du service, défini dans <a href="/admin">Administration</a>. « Modification » comprend la lecture. Le profil Administrateur a toujours tous les droits.
</span></div>

<form method="post" action="/admin/droits">@csrf
<div class="carte liste">
  <div class="defile">
  <table class="matrice-droits">
    <thead><tr>
      <th style="min-width:260px">Module</th>
      @foreach ($roles as $cle => $libelle)<th>{{ $libelle }}<small>{{ pluriel($nombre($cle), 'actif(s)') }}</small></th>@endforeach
    </tr></thead>
    <tbody>
    @foreach (P::MODULES as $module => [$titre, $aide, $type, $avecPortee])
      <tr>
        <td><b>{{ $titre }}</b><div class="note">{{ $aide }}</div></td>
        @foreach ($roles as $role => $libelle)
          @php
            $v = $matrice[$role][$module] ?? ['niveau' => 'aucun'];
            $defaut = P::DEFAUTS[$role][$module] ?? ['niveau' => 'aucun'];
            $change = ($v['niveau'] ?? 'aucun') !== ($defaut['niveau'] ?? 'aucun') || ($avecPortee && ($v['niveau'] ?? 'aucun') !== 'aucun' && ($v['portee'] ?? 'miens') !== ($defaut['portee'] ?? 'miens'));
          @endphp
          <td @class(['modifie' => $change]) data-cellule>
            <label class="visuellement-cache" for="d-{{ $role }}-{{ $module }}">{{ $titre }} pour {{ $libelle }}</label>
            <select id="d-{{ $role }}-{{ $module }}" name="droits[{{ $role }}][{{ $module }}][niveau]" data-niveau class="niveau-{{ $v['niveau'] ?? 'aucun' }}">
              @foreach ($choix[$type] as $n)<option value="{{ $n }}" @selected(($v['niveau'] ?? 'aucun') === $n)>{{ $libNiveau[$n] }}</option>@endforeach
            </select>
            @if ($avecPortee)
              <label class="visuellement-cache" for="p-{{ $role }}-{{ $module }}">Portée</label>
              <select id="p-{{ $role }}-{{ $module }}" name="droits[{{ $role }}][{{ $module }}][portee]" data-portee @if (($v['niveau'] ?? 'aucun') === 'aucun') hidden @endif>
                @foreach (P::PORTEES as $k => $lib)<option value="{{ $k }}" @selected(($v['portee'] ?? 'miens') === $k)>{{ $lib }}</option>@endforeach
              </select>
            @endif
            @if ($change)<span class="note" title="Valeur recommandée : {{ $libNiveau[$defaut['niveau'] ?? 'aucun'] }}{{ $avecPortee && ($defaut['niveau'] ?? 'aucun') !== 'aucun' ? ' · '.P::PORTEES[$defaut['portee'] ?? 'miens'] : '' }}">modifié</span>@endif
          </td>
        @endforeach
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  <div class="pied-liste">
    <span>Une case marquée « modifié » s'écarte de la valeur recommandée (survolez-la pour la voir). Chaque changement est inscrit au journal d'audit.</span>
    <button class="btn">Enregistrer les droits</button>
  </div>
</div>
</form>
<script @nonce>
  // La portée n'a de sens que si le profil a accès au module
  document.querySelectorAll('[data-cellule]').forEach(function (td) {
    var n = td.querySelector('[data-niveau]'), p = td.querySelector('[data-portee]');
    n.addEventListener('change', function () { n.className = 'niveau-' + n.value; if (p) p.hidden = n.value === 'aucun'; });
  });
</script>
@endsection
