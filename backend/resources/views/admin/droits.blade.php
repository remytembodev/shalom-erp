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

@php
  // Modules regroupés par domaine, dans l'ordre du menu ; un module absent des groupes reste affiché en fin de tableau
  $groupes = ['Commercial' => ['prospects', 'rapports_commerciaux'], 'Projets et équipe' => ['projets', 'finances_projets', 'charge', 'calendrier_equipe'],
    'Finances' => ['tresorerie', 'demandes', 'valider'], 'Opérations' => ['stock', 'couts_stock', 'maintenance', 'achats'], 'Secrétariat' => ['courrier']];
  $autres = array_diff(array_keys(P::MODULES), array_merge(...array_values($groupes)));
  if ($autres) $groupes['Autres'] = array_values($autres);
@endphp
<div class="legende-droits" role="note">
  <ul aria-label="Niveaux d'accès">
    <li><span class="pastille-niveau niveau-aucun">Aucun accès</span></li>
    <li><span class="pastille-niveau niveau-lecture">Lecture</span></li>
    <li><span class="pastille-niveau niveau-ecriture">Modification</span><small>comprend la lecture</small></li>
    <li><span class="pastille-niveau niveau-oui">Autorisé</span></li>
    <li><span class="point-modifie" aria-hidden="true"></span><small>différent de la valeur recommandée</small></li>
  </ul>
  <p><b>Portée</b> (sous le niveau) : « Ses dossiers » limite aux fiches dont la personne a la charge, et aux prospects encore attribués à personne. « Son service » ouvre aux dossiers des membres de son service, défini dans <a href="/admin">Administration</a>. Le profil Administrateur a toujours tous les droits. La Direction voit toujours tout (tous les modules, tous les dossiers) : seul son droit de modifier se règle.</p>
</div>

<form method="post" action="/admin/droits" data-suivi-modifs>@csrf
<div class="carte liste carte-droits">
  <div class="defile">
  <table class="matrice-droits">
    <thead><tr>
      <th scope="col" class="col-module">Module</th>
      @foreach ($roles as $cle => $libelle)<th scope="col">{{ $libelle }}<small>{{ pluriel($nombre($cle), 'compte(s) actif(s)') }}</small></th>@endforeach
    </tr></thead>
    @foreach ($groupes as $groupe => $modules)
    <tbody>
      <tr class="groupe"><th scope="colgroup" colspan="{{ count($roles) + 1 }}">{{ $groupe }}</th></tr>
    @foreach ($modules as $module)
      @php [$titre, $aide, $type, $avecPortee] = P::MODULES[$module]; @endphp
      <tr>
        <th scope="row" class="col-module"><b>{{ $titre }}</b><span class="note">{{ $aide }}</span></th>
        @foreach ($roles as $role => $libelle)
          @php
            $v = $matrice[$role][$module] ?? ['niveau' => 'aucun'];
            $defaut = P::DEFAUTS[$role][$module] ?? ['niveau' => 'aucun'];
            $change = ($v['niveau'] ?? 'aucun') !== ($defaut['niveau'] ?? 'aucun') || ($avecPortee && ($v['niveau'] ?? 'aucun') !== 'aucun' && ($v['portee'] ?? 'miens') !== ($defaut['portee'] ?? 'miens'));
            $recommande = $libNiveau[$defaut['niveau'] ?? 'aucun'].($avecPortee && ($defaut['niveau'] ?? 'aucun') !== 'aucun' ? ', '.P::PORTEES[$defaut['portee'] ?? 'miens'] : '');
          @endphp
          <td @class(['modifie' => $change]) data-cellule @if ($change) title="Valeur recommandée : {{ $recommande }}" @endif>
            <label class="visuellement-cache" for="d-{{ $role }}-{{ $module }}">{{ $titre }} pour {{ $libelle }}</label>
            @php $verrou = P::verrouille($role, $module); @endphp
            <select id="d-{{ $role }}-{{ $module }}" name="droits[{{ $role }}][{{ $module }}][niveau]" data-niveau class="niveau niveau-{{ $v['niveau'] ?? 'aucun' }}">
              @foreach ($choix[$type] as $n)@continue($verrou && $n === 'aucun')<option value="{{ $n }}" @selected(($v['niveau'] ?? 'aucun') === $n)>{{ $libNiveau[$n] }}</option>@endforeach
            </select>
            @if ($avecPortee && $verrou)
              {{-- La direction voit tous les dossiers : portée non modifiable --}}
              <input type="hidden" name="droits[{{ $role }}][{{ $module }}][portee]" value="tout"><span class="note portee-fixe">Tout</span>
            @elseif ($avecPortee)
              <label class="visuellement-cache" for="p-{{ $role }}-{{ $module }}">Portée de {{ $titre }} pour {{ $libelle }}</label>
              <select id="p-{{ $role }}-{{ $module }}" name="droits[{{ $role }}][{{ $module }}][portee]" data-portee class="portee" @if (($v['niveau'] ?? 'aucun') === 'aucun') hidden @endif>
                @foreach (P::PORTEES as $k => $lib)<option value="{{ $k }}" @selected(($v['portee'] ?? 'miens') === $k)>{{ $lib }}</option>@endforeach
              </select>
            @endif
            @if ($change)<span class="point-modifie"><span class="visuellement-cache">Modifié. Valeur recommandée : {{ $recommande }}</span></span>@endif
          </td>
        @endforeach
      </tr>
    @endforeach
    </tbody>
    @endforeach
  </table>
  </div>
  <div class="barre-enregistrement">
    <span data-etat-modifs data-repos="Chaque changement est inscrit au journal d'audit.">Chaque changement est inscrit au journal d'audit.</span>
    <button class="btn">Enregistrer les droits</button>
  </div>
</div>
</form>
<script @nonce>
  // La portée n'a de sens que si le profil a accès au module
  document.querySelectorAll('[data-cellule]').forEach(function (td) {
    var n = td.querySelector('[data-niveau]'), p = td.querySelector('[data-portee]');
    n.addEventListener('change', function () { n.className = 'niveau niveau-' + n.value; if (p) p.hidden = n.value === 'aucun'; });
  });
</script>
@endsection
