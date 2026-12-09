{{-- Fiche projet : ce que voit le client dans son espace (visibilité, actualités du chantier, échanges). --}}
@php
  $peutPublier = \App\Support\EspaceClient::peutPublier($u, $p);
  $accesClient = $p->tiers ? $p->tiers->comptes->where('actif', true)->whereNotNull('active_le')->count() : 0;
  $actualites = $p->actualites()->with(['photos', 'user:id,name'])->limit(5)->get();
@endphp
<div class="carte" id="espace-client">
  <div class="carte-tete"><h2>Espace client</h2>
    <span class="badge {{ $p->visible_client ? 'ok' : '' }}">{{ $p->visible_client ? 'Visible du client' : 'Caché du client' }}</span></div>
  <p class="note" style="margin-top:0">
    @if (! $p->tiers) Ce projet n'est rattaché à aucun client.
    @elseif ($accesClient) {{ pluriel($accesClient, 'contact(s)') }} de {{ $p->tiers->nom }} {{ $accesClient > 1 ? 'suivent' : 'suit' }} ce projet : étapes et avancement, actualités ci-dessous, documents marqués « Visible du client », devis et factures.
    @else Aucun contact de {{ $p->tiers->nom }} n'a encore activé son accès. @if ($p->tiers->visiblePar($u))<a href="/prospects/{{ $p->tiers_id }}#espace-client">Inviter un contact</a>@endif
    @endif
  </p>
  @if ($peutPublier)
  <div class="ligne" style="gap:8px;flex-wrap:wrap;margin-bottom:12px">
    <form method="post" action="/projets/{{ $p->id }}/visible-client" style="margin:0">@csrf<input type="hidden" name="visible" value="{{ $p->visible_client ? 0 : 1 }}">
      <button class="btn clair petit"><x-icone nom="oeil" taille="15" />{{ $p->visible_client ? 'Cacher au client' : 'Montrer au client' }}</button></form>
    @if ($p->tiers)<form method="post" action="/projets/{{ $p->id }}/echanges" style="margin:0">@csrf<button class="btn clair petit"><x-icone nom="message" taille="15" />Échanges avec le client</button></form>@endif
  </div>
  <details @if ($errors->has('texte') || $errors->has('photos') || $errors->has('photos.*')) open @endif>
    <summary class="btn petit"><x-icone nom="image" taille="15" />Publier une actualité</summary>
    <form method="post" action="/projets/{{ $p->id }}/actualites" enctype="multipart/form-data" class="pile" style="margin-top:12px">@csrf
      <label>Où en est le chantier ?<textarea name="texte" rows="3" maxlength="3000" required placeholder="Ex. : Les fondations sont coulées, la pose des murs commence lundi.">{{ old('texte') }}</textarea></label>
      <label>Photos (10 au plus)<input type="file" name="photos[]" accept="image/*" multiple data-brut></label>
      <p class="note" style="margin:0">{{ $p->visible_client && $accesClient ? 'Le client sera prévenu par e-mail et sur son téléphone.' : 'Le client la verra dès que le projet lui sera visible.' }}</p>
      <p style="margin:0"><button class="btn petit"><x-icone nom="envoyer" taille="15" />Publier</button></p>
    </form>
  </details>
  @endif
  @foreach ($actualites as $a)
  <div class="actu-equipe">
    <p class="note" style="margin-bottom:4px">{{ $a->created_at->translatedFormat('j F Y, H:i') }} · {{ $a->user?->name ?? 'Ancien utilisateur' }}</p>
    <p>{!! nl2br(e($a->texte)) !!}</p>
    @if ($a->photos->count())<div class="actu-photos">@foreach ($a->photos as $ph)<a href="/actualites/photos/{{ $ph->id }}" target="_blank" rel="noopener"><img src="/actualites/photos/{{ $ph->id }}" alt="Photo du chantier" loading="lazy"></a>@endforeach</div>@endif
    @if ($peutPublier)<form method="post" action="/actualites/{{ $a->id }}/supprimer" style="margin:8px 0 0">@csrf<button class="btn clair petit" data-confirmer="Le client ne la verra plus et ses photos seront effacées." data-confirmer-titre="Retirer cette actualité ?" data-confirmer-bouton="Retirer" data-danger><x-icone nom="poubelle" taille="14" />Retirer</button></form>@endif
  </div>
  @endforeach
</div>
