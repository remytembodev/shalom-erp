// Shalom ERP — comportements de l'interface, sans dépendance.

/*
 * Lecture d'un nombre saisi — même règle que le serveur (Erp::nombre) :
 * « 1 234,56 », « 1.234,56 » et « 1,234.56 » valent 1234,56 ; « 1.500 » ou « 1,500 » sont ambigus pour un montant.
 * Renvoie { n: nombre } ou { erreur: message }. strict = false pour les quantités (« 1,500 » = 1,5).
 */
window.lireNombre = function (v, strict) {
  var brut = String(v == null ? '' : v).trim();
  var s = brut.replace(/[\s  ']/g, '');
  if (s === '') return { n: 0, vide: true };
  var neg = /^[-−]/.test(s); s = s.replace(/^[-−]+/, '');
  if (!/^[0-9.,]*[0-9][0-9.,]*$/.test(s)) return { erreur: '« ' + brut + ' » n\'est pas un nombre valide.' };
  var groupes = function (e, sep) { return new RegExp('^\\d{1,3}(\\' + sep + '\\d{3})*$').test(e); };
  var p = s.lastIndexOf('.'), c = s.lastIndexOf(','), n;
  if (p >= 0 && c >= 0) {
    var dec = Math.max(p, c), mil = dec === p ? ',' : '.', ent = s.slice(0, dec), fr = s.slice(dec + 1);
    if (!/^\d+$/.test(fr) || !groupes(ent, mil)) return { erreur: '« ' + brut + ' » est mal écrit : utilisez par exemple 1 234,56.' };
    n = ent.split(mil).join('') + '.' + fr;
  } else if (p >= 0 || c >= 0) {
    var sep = p >= 0 ? '.' : ',';
    if (s.split(sep).length > 2) {
      if (!groupes(s, sep)) return { erreur: '« ' + brut + ' » est mal écrit : utilisez par exemple 1 234 567.' };
      n = s.split(sep).join('');
    } else {
      if (strict !== false && new RegExp('^\\d{1,3}\\' + sep + '\\d{3}$').test(s)) {
        var a = s.split(sep);
        return { erreur: '« ' + brut + ' » est ambigu : écrivez ' + a[0] + a[1] + ' ou ' + a[0] + ',' + (a[1].replace(/0+$/, '') || '0') + '.' };
      }
      n = s.replace(',', '.');
      if (/^\.|\.$/.test(n)) return { erreur: '« ' + brut + ' » n\'est pas un nombre valide.' };
    }
  } else n = s;
  return { n: (neg ? -1 : 1) * parseFloat(n) };
};
(function () {
  'use strict';
  var $ = function (sel, el) { return (el || document).querySelector(sel); };
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };
  var stocker = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } };
  var interactif = 'a, button, input, select, textarea, label, summary, details, [role=button]';

  // Animation d'ouverture : retirée une fois la page chargée, après 1,9 s au minimum
  if (document.documentElement.classList.contains('avec-lancement')) {
    var finir = function () {
      setTimeout(function () {
        document.documentElement.classList.add('lancement-fin');
        setTimeout(function () { var l = $('.lancement'); if (l) l.remove(); document.documentElement.classList.remove('avec-lancement', 'lancement-fin'); }, 500);
      }, Math.max(0, 1900 - performance.now()));
    };
    if (document.readyState === 'complete') finir(); else window.addEventListener('load', finir);
  }

  // Choix dans une longue liste (clients, fournisseurs, articles) : recherche au fil de la saisie
  $$('.choix-distant').forEach(function (bloc) {
    var cache = bloc.querySelector('input[type=hidden]'), saisie = bloc.querySelector('.choix-distant-saisie'), liste = bloc.querySelector('.choix-distant-liste');
    var id = 'cd-' + Math.random().toString(36).slice(2); liste.id = id; saisie.setAttribute('aria-controls', id);
    var resultats = [], actif = -1, minuterie = null, demande = 0;
    var fermer = function () { liste.hidden = true; saisie.setAttribute('aria-expanded', 'false'); actif = -1; };
    var choisir = function (r) { cache.value = r.id; saisie.value = r.nom; saisie.setCustomValidity(''); fermer(); cache.dispatchEvent(new Event('change', { bubbles: true })); };
    var afficher = function () {
      liste.textContent = '';
      if (!resultats.length) { var v = document.createElement('li'); v.className = 'vide'; v.textContent = 'Aucun résultat'; liste.appendChild(v); }
      resultats.forEach(function (r, i) {
        var li = document.createElement('li'); li.setAttribute('role', 'option'); li.id = id + '-' + i;
        li.setAttribute('aria-selected', i === actif ? 'true' : 'false');
        var b = document.createElement('b'); b.textContent = r.nom; li.appendChild(b);
        if (r.detail) { var s = document.createElement('span'); s.textContent = r.detail; li.appendChild(s); }
        li.addEventListener('mousedown', function (e) { e.preventDefault(); choisir(r); });
        liste.appendChild(li);
      });
      liste.hidden = false; saisie.setAttribute('aria-expanded', 'true');
      if (actif >= 0) saisie.setAttribute('aria-activedescendant', id + '-' + actif); else saisie.removeAttribute('aria-activedescendant');
    };
    var chercher = function () {
      var n = ++demande;
      fetch(bloc.dataset.liste + '?q=' + encodeURIComponent(saisie.value.trim()), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (d) { if (n !== demande) return; resultats = d; actif = d.length ? 0 : -1; afficher(); })
        .catch(function () {});
    };
    saisie.addEventListener('input', function () { cache.value = ''; clearTimeout(minuterie); minuterie = setTimeout(chercher, 200); });
    saisie.addEventListener('focus', function () { if (!cache.value) chercher(); });
    saisie.addEventListener('blur', function () { setTimeout(fermer, 120); if (!cache.value) saisie.value = ''; });
    saisie.addEventListener('keydown', function (e) {
      if (liste.hidden && e.key === 'ArrowDown') { chercher(); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!resultats.length) return; actif = (actif + (e.key === 'ArrowDown' ? 1 : -1) + resultats.length) % resultats.length; afficher(); }
      else if (e.key === 'Enter' && !liste.hidden && actif >= 0) { e.preventDefault(); choisir(resultats[actif]); }
      else if (e.key === 'Escape') { fermer(); }
    });
    var form = bloc.closest('form');
    if (form && saisie.hasAttribute('data-requis')) form.addEventListener('submit', function (e) {
      if (!cache.value) { e.preventDefault(); saisie.setCustomValidity('Choisissez un élément dans la liste.'); saisie.reportValidity(); }
    }, true);
  });

  // Listes qui appliquent le filtre dès qu'on change de valeur
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-envoi-auto]') && e.target.form) e.target.form.submit();
  });

  // Afficher / masquer le mot de passe
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-voir-mdp]');
    if (!b) return;
    var champ = b.parentNode.querySelector('input');
    var visible = champ.type === 'password';
    champ.type = visible ? 'text' : 'password';
    b.setAttribute('aria-pressed', visible ? 'true' : 'false');
    b.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    champ.focus();
  });

  // Impression
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-imprimer]');
    if (b) { e.preventDefault(); window.print(); }
  });

  // ---------- Confirmation à l'écran ----------
  var dlgConf = $('#confirmation');
  document.addEventListener('submit', function (e) {
    var f = e.target, m = f.getAttribute('data-confirmer');
    if (!m || f.dataset.confirme === '1') return;
    e.preventDefault();
    var soumetteur = e.submitter || null;
    if (!dlgConf || !dlgConf.showModal) { if (window.confirm(m)) { f.dataset.confirme = '1'; f.requestSubmit ? f.requestSubmit(soumetteur) : f.submit(); } return; }
    $('#confirmation-titre').textContent = f.getAttribute('data-confirmer-titre') || 'Confirmer';
    $('[data-texte]', dlgConf).textContent = m;
    var valider = $('[data-valider]', dlgConf);
    valider.className = 'btn' + (f.hasAttribute('data-danger') ? ' danger' : '');
    valider.textContent = f.getAttribute('data-confirmer-bouton') || 'Confirmer';
    dlgConf.returnValue = '';
    dlgConf.onclose = function () {
      if (dlgConf.returnValue !== 'ok') return;
      f.dataset.confirme = '1';
      if (f.requestSubmit) f.requestSubmit(soumetteur && soumetteur.form === f ? soumetteur : undefined); else f.submit();
      setTimeout(function () { delete f.dataset.confirme; }, 500);
    };
    dlgConf.showModal();
  });

  // ---------- Panneaux latéraux ----------
  function ouvrir(id) {
    var d = document.getElementById(id);
    if (!d || !d.showModal || d.open) return false;
    d.showModal();
    var champ = $('input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([type=file]), select, textarea', d);
    if (champ) setTimeout(function () { champ.focus(); }, 30);
    return true;
  }
  // Un bouton data-ouvrir peut préremplir son panneau : data-valeurs='{"action": "/url", "champ": "valeur", ...}'.
  // « action » devient l'adresse du formulaire (et le champ caché _action, pour rouvrir après une erreur) ;
  // les autres clés remplissent les champs du même nom, ou le texte des éléments data-valeur="clé".
  function preremplir(bouton) {
    var brut = bouton.getAttribute('data-valeurs'), d = document.getElementById(bouton.getAttribute('data-ouvrir'));
    if (!brut || !d) return;
    var v; try { v = JSON.parse(brut); } catch (err) { return; }
    var f = $('form', d);
    Object.keys(v).forEach(function (k) {
      var val = v[k] == null ? '' : String(v[k]);
      if (k === 'action' && f) { f.setAttribute('action', val); var c = $('input[name=_action]', f); if (c) c.value = val; return; }
      $$('[name="' + k + '"]', d).forEach(function (ch) { ch.value = val; });
      $$('[data-valeur="' + k + '"]', d).forEach(function (el) { el.textContent = val; });
    });
  }
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-ouvrir]');
    if (o) { preremplir(o); if (ouvrir(o.getAttribute('data-ouvrir'))) e.preventDefault(); return; }
    var f = e.target.closest('[data-fermer]');
    if (f) { var d = f.closest('dialog'); if (d) d.close(); return; }
    // Clic sur le voile d'un panneau : on ferme
    if (e.target.matches && e.target.matches('dialog.panneau')) e.target.close();
  });
  $$('dialog.panneau[data-ouvert]').forEach(function (d) { d.showModal(); });
  if (location.hash && /^#[\w-]+$/.test(location.hash)) ouvrir(location.hash.slice(1));

  // ---------- Menu latéral : réduire, replier les sections ----------
  var racine = document.documentElement;
  $$('[data-replier-menu]').forEach(function (b) {
    var maj = function () { var r = racine.classList.contains('menu-reduit'); b.setAttribute('aria-label', r ? 'Agrandir le menu' : 'Réduire le menu'); b.title = b.getAttribute('aria-label'); };
    maj();
    b.addEventListener('click', function () { racine.classList.toggle('menu-reduit'); stocker('menu-reduit', racine.classList.contains('menu-reduit') ? '1' : '0'); maj(); });
  });
  // Téléphone : le menu est un tiroir ouvert par le bouton ☰ (fermé par le voile, Échap ou un lien)
  var boutonMenu = $('[data-ouvrir-menu]'), menu = $('#menu');
  var basculerMenu = function (ouvrir) {
    if (!boutonMenu || !menu) return;
    racine.classList.toggle('menu-ouvert', ouvrir);
    boutonMenu.setAttribute('aria-expanded', ouvrir ? 'true' : 'false');
    boutonMenu.setAttribute('aria-label', ouvrir ? 'Fermer le menu' : 'Ouvrir le menu');
    if (ouvrir) { var actif = $('a.lien.actif', menu) || $('a', menu); if (actif) actif.focus(); } else if (menu.contains(document.activeElement)) boutonMenu.focus();
  };
  if (boutonMenu) boutonMenu.addEventListener('click', function () { basculerMenu(!racine.classList.contains('menu-ouvert')); });
  $$('[data-fermer-menu]').forEach(function (v) { v.addEventListener('click', function () { basculerMenu(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && racine.classList.contains('menu-ouvert')) basculerMenu(false); });
  if (menu) menu.addEventListener('click', function (e) { if (e.target.closest('a.lien')) racine.classList.remove('menu-ouvert'); });
  if (window.matchMedia) matchMedia('(min-width: 901px)').addEventListener('change', function (m) { if (m.matches) basculerMenu(false); });

  $$('.menu .groupe[data-section]').forEach(function (g) {
    var t = $('.titre', g); if (!t) return;
    var cle = 'section-' + g.dataset.section;
    if (stocker(cle) === '0' && !g.hasAttribute('data-actif')) t.setAttribute('aria-expanded', 'false');
    t.addEventListener('click', function () {
      var ouvert = t.getAttribute('aria-expanded') !== 'false';
      t.setAttribute('aria-expanded', ouvert ? 'false' : 'true');
      stocker(cle, ouvert ? '0' : '1');
    });
  });

  // ---------- Menus déroulants : un seul ouvert, fermeture au clic dehors et Échap ----------
  document.addEventListener('click', function (e) {
    $$('details.deroulant[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    $$('details.deroulant[open]').forEach(function (d) { d.removeAttribute('open'); var s = $('summary', d); if (s) s.focus(); });
  });
  // Un menu ouvert dans une zone qui défile (tableau, liste) est positionné par rapport à l'écran pour ne pas être coupé
  var placer = function (d) {
    var panneau = $('.deroulant-panneau', d), bouton = $('summary', d);
    if (!panneau || !bouton) return;
    panneau.classList.remove('flottant'); panneau.style.top = panneau.style.left = '';
    if (!d.closest('.defile, .carte.liste')) return;
    panneau.classList.add('flottant');
    var r = bouton.getBoundingClientRect(), h = panneau.offsetHeight, w = panneau.offsetWidth;
    var bas = window.innerHeight - r.bottom > h + 12 || r.top < h + 12;
    panneau.style.top = (bas ? r.bottom + 6 : r.top - h - 6) + 'px';
    var aGauche = d.closest('td.actions-ligne') ? r.right - w : r.left;
    panneau.style.left = Math.max(12, Math.min(aGauche, window.innerWidth - w - 12)) + 'px';
  };
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!(d.matches && d.matches('details.deroulant')) || !d.open) return;
    $$('details.deroulant[open]').forEach(function (x) { if (x !== d && !x.contains(d)) x.removeAttribute('open'); });
    placer(d);
  }, true);
  var fermerFlottants = function () { $$('details.deroulant[open]').forEach(function (d) { if (d.closest('.defile, .carte.liste')) d.removeAttribute('open'); }); };
  window.addEventListener('resize', fermerFlottants);
  document.addEventListener('scroll', function (e) {
    // On ignore le défilement à l'intérieur du menu lui-même
    if (e.target && e.target.closest && e.target.closest('.deroulant-panneau')) return;
    fermerFlottants();
  }, true);

  // ---------- Onglets sur une seule page (Administration) ----------
  // Liens [data-onglet-lien="x"] et blocs [data-onglet="x"] : un seul bloc visible. Le dernier onglet ouvert est retenu,
  // pour y revenir après un enregistrement (le serveur renvoie sur la même page, sans l'ancre).
  (function () {
    var liens = $$('[data-onglet-lien]'), blocs = $$('[data-onglet]');
    if (!liens.length) return;
    var cle = 'onglet:' + location.pathname;
    var existe = function (o) { return blocs.some(function (b) { return b.dataset.onglet === o; }); };
    var montrer = function (o) {
      if (!existe(o)) o = liens[0].dataset.ongletLien;
      blocs.forEach(function (b) { b.hidden = b.dataset.onglet !== o; });
      $$('[data-masque-sur-onglet]').forEach(function (m) { m.hidden = m.dataset.masqueSurOnglet === o; });
      liens.forEach(function (a) { if (a.dataset.ongletLien === o) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
      try { sessionStorage.setItem(cle, o); } catch (e) {}
    };
    document.addEventListener('click', function (e) {
      var a = e.target.closest('[data-onglet-lien], [data-aller-onglet]');
      if (!a) return;
      e.preventDefault();
      var o = a.dataset.ongletLien || a.dataset.allerOnglet;
      montrer(o);
      history.replaceState(null, '', '#' + o);
      if (a.dataset.allerOnglet) { var nav = liens[0].parentNode; nav.scrollIntoView({ block: 'start' }); }
    });
    var depart = location.hash.slice(1);
    if (!existe(depart)) { try { depart = sessionStorage.getItem(cle); } catch (e) { depart = null; } }
    montrer(depart);
  })();

  // ---------- Liste filtrable sur la page (utilisateurs) : recherche au fil de la saisie et filtre d'état ----------
  // <tr data-texte="…" data-etats="actif a-faire">, <input data-filtre-texte>, <button data-filtre-etat="a-faire" aria-pressed>
  $$('[data-liste-filtrable]').forEach(function (zone) {
    var champ = $('[data-filtre-texte]', zone), boutons = $$('[data-filtre-etat]', zone), etat = '';
    var lignes = $$('tbody tr[data-texte]', zone), vide = $('tr.aucun-resultat', zone);
    var normaliser = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var appliquer = function () {
      var mots = normaliser(champ ? champ.value : '').split(/\s+/).filter(Boolean), n = 0;
      lignes.forEach(function (tr) {
        var texte = normaliser(tr.dataset.texte), etats = ' ' + tr.dataset.etats + ' ';
        var ok = (!etat || etats.indexOf(' ' + etat + ' ') >= 0) && mots.every(function (m) { return texte.indexOf(m) >= 0; });
        tr.hidden = !ok; if (ok) n++;
      });
      if (vide) vide.hidden = n > 0;
    };
    if (champ) champ.addEventListener('input', appliquer);
    boutons.forEach(function (b) {
      b.addEventListener('click', function () {
        etat = b.dataset.filtreEtat;
        boutons.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        appliquer();
      });
    });
  });

  // ---------- Formulaires longs (paramètres, droits) : nombre de changements non enregistrés dans la barre du bas ----------
  $$('form[data-suivi-modifs]').forEach(function (f) {
    var etat = $('[data-etat-modifs]', f), envoi = false;
    var champs = $$('input:not([type=hidden]), select, textarea', f);
    var initial = function (c) {
      if (c.type === 'checkbox' || c.type === 'radio') return c.defaultChecked;
      if (c.tagName === 'SELECT') {
        var o = Array.prototype.filter.call(c.options, function (x) { return x.defaultSelected; })[0] || c.options[0];
        return o ? o.value : '';
      }
      return c.defaultValue;
    };
    var actuel = function (c) { return c.type === 'checkbox' || c.type === 'radio' ? c.checked : c.value; };
    var compter = function () { return champs.filter(function (c) { return actuel(c) !== initial(c); }).length; };
    var maj = function () {
      var n = compter();
      f.classList.toggle('a-enregistrer', n > 0);
      if (etat) etat.textContent = n ? (n === 1 ? '1 modification non enregistrée' : n + ' modifications non enregistrées') : etat.dataset.repos;
    };
    f.addEventListener('input', maj);
    f.addEventListener('change', maj);
    f.addEventListener('submit', function () { envoi = true; });
    // Quitter la page avec des changements non enregistrés : le navigateur demande confirmation
    window.addEventListener('beforeunload', function (e) { if (!envoi && compter()) { e.preventDefault(); e.returnValue = ''; } });
  });

  // ---------- Copier un texte (clé de double authentification, codes de secours) ----------
  // Le presse-papiers n'est accessible qu'en HTTPS : sans lui, le bouton est retiré plutôt que de ne rien faire.
  if (!navigator.clipboard) $$('[data-copier]').forEach(function (b) { b.hidden = true; });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copier]');
    if (!b || !navigator.clipboard) return;
    navigator.clipboard.writeText(b.getAttribute('data-copier')).then(function () {
      var avant = b.innerHTML;
      b.textContent = 'Copié';
      setTimeout(function () { b.innerHTML = avant; }, 1800);
    });
  });

  // ---------- Messages éphémères ----------
  $$('.toast').forEach(function (t) {
    var partir = function () { t.classList.add('sortie'); setTimeout(function () { t.remove(); }, 260); };
    var minuteur = setTimeout(partir, 6000);
    t.addEventListener('mouseenter', function () { clearTimeout(minuteur); });
    t.addEventListener('mouseleave', function () { minuteur = setTimeout(partir, 3000); });
    var b = $('.toast-fermer', t); if (b) b.addEventListener('click', partir);
  });

  // ---------- Palette de commandes (Ctrl K) ----------
  var palette = $('#palette');
  if (palette && palette.showModal) {
    var champ = $('input', palette), liste = $('#palette-liste'), destinations = [];
    try { destinations = JSON.parse($('#palette-destinations').textContent); } catch (e) {}
    var choix = 0, visibles = [];
    var sansAccent = function (s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    var dessiner = function () {
      var q = sansAccent(champ.value.trim());
      visibles = destinations.filter(function (d) { return !q || sansAccent(d.libelle + ' ' + d.groupe).indexOf(q) !== -1; }).slice(0, 8);
      if (q) visibles.push({ url: '/recherche?q=' + encodeURIComponent(champ.value.trim()), libelle: 'Rechercher « ' + champ.value.trim() + ' » dans toutes les données', groupe: '', recherche: true });
      choix = Math.min(choix, Math.max(visibles.length - 1, 0));
      liste.innerHTML = '';
      visibles.forEach(function (d, i) {
        var li = document.createElement('li');
        li.setAttribute('role', 'option'); li.id = 'palette-opt-' + i;
        li.setAttribute('aria-selected', i === choix ? 'true' : 'false');
        if (d.recherche) li.className = 'rechercher';
        li.textContent = d.libelle;
        if (d.groupe) { var s = document.createElement('small'); s.textContent = d.groupe; li.appendChild(s); }
        li.addEventListener('mousedown', function (e) { e.preventDefault(); location.href = d.url; });
        liste.appendChild(li);
      });
      champ.setAttribute('aria-activedescendant', visibles.length ? 'palette-opt-' + choix : '');
    };
    var montrer = function () { champ.value = ''; choix = 0; dessiner(); palette.showModal(); champ.focus(); };
    champ.addEventListener('input', function () { choix = 0; dessiner(); });
    champ.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); choix = (choix + 1) % Math.max(visibles.length, 1); dessiner(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); choix = (choix - 1 + visibles.length) % Math.max(visibles.length, 1); dessiner(); }
      else if (e.key === 'Enter' && visibles[choix]) { e.preventDefault(); location.href = visibles[choix].url; }
    });
    palette.addEventListener('click', function (e) { if (e.target === palette) palette.close(); });
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); if (!palette.open) montrer(); }
    });
    var barre = $('[data-palette-ouvrir]');
    if (barre) {
      var entree = $('input', barre);
      var ouvrirDepuisBarre = function (e) { if (entree.value) return; e.preventDefault(); entree.blur(); montrer(); };
      entree.addEventListener('mousedown', ouvrirDepuisBarre);
      entree.addEventListener('keydown', function (e) { if (!entree.value && e.key.length === 1 && !e.ctrlKey && !e.metaKey) { e.preventDefault(); montrer(); champ.value = e.key; dessiner(); } });
    }
  }

  // ---------- Lignes de tableau cliquables ----------
  document.addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest(interactif)) return;
    if (window.getSelection && String(window.getSelection())) return;
    if (e.ctrlKey || e.metaKey) window.open(tr.dataset.href, '_blank'); else location.href = tr.dataset.href;
  });

  // ---------- Tri des colonnes (sur la page affichée) ----------
  // Listes en cartes sur téléphone : chaque cellule reçoit le libellé de sa colonne (affiché par le CSS sous 700 px)
  $$('table[data-triable]').forEach(function (table) {
    var titres = $$('thead th', table).map(function (th) { return th.textContent.trim(); });
    table.classList.add('en-cartes');
    $$('tbody tr', table).forEach(function (tr) {
      var i = 0;
      Array.prototype.forEach.call(tr.children, function (td) {
        if (!td.hasAttribute('data-etiquette') && titres[i] !== undefined) td.setAttribute('data-etiquette', titres[i]);
        // Cellule à plusieurs éléments (nom, badge, note) : un seul bloc en face du libellé, sinon ils s'écrasent en colonnes
        if (i > 0 && !td.classList.contains('actions-ligne') && td.childNodes.length > 1) {
          var bloc = document.createElement('span'); bloc.className = 'valeur-carte';
          while (td.firstChild) bloc.appendChild(td.firstChild);
          td.appendChild(bloc);
        }
        i += td.colSpan || 1;
      });
    });
  });
  $$('table[data-triable]').forEach(function (table) {
    var corps = table.tBodies[0]; if (!corps) return;
    $$('thead th', table).forEach(function (th, idx) {
      if (th.hasAttribute('data-sans-tri') || !th.textContent.trim()) return;
      th.setAttribute('data-tri', ''); th.tabIndex = 0; th.setAttribute('role', 'columnheader');
      var trier = function () {
        var sens = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        $$('thead th', table).forEach(function (x) { x.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', sens);
        var valeur = function (tr) {
          var td = tr.children[idx]; if (!td) return '';
          var v = td.getAttribute('data-valeur'); if (v !== null) return isNaN(+v) || v === '' ? v.toLowerCase() : +v;
          var t = td.textContent.trim();
          var d = t.match(/^(\d{2})\/(\d{2})\/(\d{4})/); if (d) return +(d[3] + d[2] + d[1]);
          var n = t.replace(/[\s  ]/g, '').replace(/[^\d,.\-−]/g, '').replace('−', '-').replace(',', '.');
          if (n && /\d/.test(n) && !isNaN(+n) && /^[\d\s  ,.\-−+$]+(USD|CDF|\$|%|h)?$/i.test(t.replace(/[\s  ]/g, ''))) return +n;
          return t.toLowerCase();
        };
        var lignes = $$('tr', corps).filter(function (tr) { return !tr.hasAttribute('data-fixe'); });
        lignes.sort(function (a, b) { var x = valeur(a), y = valeur(b); var r = x < y ? -1 : x > y ? 1 : 0; return sens === 'ascending' ? r : -r; });
        lignes.forEach(function (tr) { corps.appendChild(tr); });
      };
      th.addEventListener('click', trier);
      th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); trier(); } });
    });
  });

  // ---------- Zones de dépôt de fichier ----------
  var taille = function (o) { return o > 1048576 ? (o / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(o / 1024)) + ' Ko'; };
  var svg = function (d) { return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };
  $$('input[type=file]').forEach(function (input) {
    if (input.closest('.depot') || input.hasAttribute('data-brut')) return;
    var zone = document.createElement('span');
    zone.className = 'depot';
    input.parentNode.insertBefore(zone, input);
    var vide = '<span class="depot-icone">' + svg('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>') + '</span><span><b>Glissez un fichier</b> ou cliquez pour parcourir</span><small>' + (input.getAttribute('data-aide') || (input.accept && /image/.test(input.accept) ? 'PDF ou photo · 10 Mo max.' : '10 Mo max.')) + '</small>';
    var habillage = document.createElement('span'); habillage.style.display = 'contents';
    zone.appendChild(habillage); zone.appendChild(input);
    var maj = function () {
      var f = input.files && input.files[0];
      zone.classList.toggle('rempli', !!f);
      if (!f) { habillage.innerHTML = vide; return; }
      var ext = (f.name.split('.').pop() || '').toUpperCase().slice(0, 4);
      habillage.innerHTML = '<span class="depot-icone" style="font-size:.7rem;font-weight:700">' + (ext || svg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>')) + '</span><span class="depot-texte"><b></b><small>' + taille(f.size) + ' · prêt à envoyer · cliquez pour changer</small></span>';
      habillage.querySelector('b').textContent = f.name;
    };
    maj();
    input.addEventListener('change', maj);
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.add('survol'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.remove('survol'); }); });
  });

  // ---------- Service puis personne : la liste des personnes se limite au service choisi ----------
  $$('select[data-service-pour]').forEach(function (service) {
    var personne = document.getElementById(service.getAttribute('data-service-pour'));
    if (!personne) return;
    var maj = function (changement) {
      var v = service.value;
      $$('optgroup', personne).forEach(function (g) {
        var garder = !v || g.getAttribute('data-service') === v;
        g.hidden = !garder; g.disabled = !garder;
      });
      var choisie = personne.selectedOptions[0];
      if (changement && choisie && choisie.parentNode.tagName === 'OPTGROUP' && choisie.parentNode.disabled) personne.value = '';
    };
    service.addEventListener('change', function () { maj(true); });
    maj(false);
  });

  // ---------- Signature du client (bon d'intervention) ----------
  // Les traits sont relevés en coordonnées 0 à 1 et envoyés au serveur, qui redessine lui-même l'image.
  $$('form[data-signature]').forEach(function (f) {
    var c = $('.pave-signature', f), ctx = c.getContext('2d'), traits = [], trait = null;
    ctx.lineWidth = 2.5; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0B1F3A';
    var point = function (e) {
      var r = c.getBoundingClientRect();
      return [Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (e.clientY - r.top) / r.height))];
    };
    var dessiner = function (a, b) { ctx.beginPath(); ctx.moveTo(a[0] * c.width, a[1] * c.height); ctx.lineTo(b[0] * c.width, b[1] * c.height); ctx.stroke(); };
    c.addEventListener('pointerdown', function (e) { e.preventDefault(); c.setPointerCapture(e.pointerId); trait = [point(e)]; traits.push(trait); });
    c.addEventListener('pointermove', function (e) { if (!trait) return; var p = point(e); dessiner(trait[trait.length - 1], p); trait.push(p); });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { c.addEventListener(ev, function () { trait = null; }); });
    $('[data-effacer]', f).addEventListener('click', function () { traits = []; ctx.clearRect(0, 0, c.width, c.height); });
    f.addEventListener('submit', function (e) {
      if (!traits.some(function (t) { return t.length > 1; })) { e.preventDefault(); c.focus(); c.classList.add('vide'); return; }
      f.querySelectorAll('[data-recopier]').forEach(function (cache) {
        var source = document.querySelector('form:not([data-signature]) [name="' + cache.name + '"]');
        if (source) cache.value = source.value;
      });
      f.elements.namedItem('traits').value = JSON.stringify(traits.map(function (t) { return t.map(function (p) { return [+p[0].toFixed(4), +p[1].toFixed(4)]; }); }));
    });
  });

  // ---------- Comptes administrateur : confirmation par mot de passe ----------
  // Activer, désactiver, promouvoir, rétrograder un administrateur ou changer son mot de passe : le mot de passe
  // de l'administrateur connecté est demandé avant l'envoi (le serveur le vérifie de toute façon).
  (function () {
    var dlg = $('#confirmer-mdp');
    if (!dlg) return;
    $$('form[data-compte-admin]').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        // Dans une ligne de tableau, les champs ne sont pas DANS le formulaire : on passe par form.elements
        if (f.elements.namedItem('confirmation')) return;
        var role = f.elements.namedItem('role'), actif = f.elements.namedItem('actif'), mdp = f.elements.namedItem('password');
        var etaitAdmin = f.dataset.compteAdmin === '1', devientAdmin = role && role.value === 'admin';
        var change = f.hasAttribute('data-creation') || (actif && (actif.checked ? '1' : '0') !== f.dataset.actif) || (role && role.value !== f.dataset.role) || (mdp && mdp.value !== '');
        if (!(etaitAdmin || devientAdmin) || !change) return;
        e.preventDefault();
        var champ = dlg.querySelector('[name=mdp]'); champ.value = '';
        dlg.showModal(); champ.focus();
        dlg.onclose = function () {
          if (dlg.returnValue !== 'ok' || !champ.value) return;
          var cache = document.createElement('input'); cache.type = 'hidden'; cache.name = 'confirmation'; cache.value = champ.value;
          f.appendChild(cache); champ.value = ''; f.submit();
        };
      });
    });
    dlg.querySelector('[data-annuler]').addEventListener('click', function () { dlg.close(''); });
  })();

  // ---------- Notifications push de ce navigateur ----------
  // Le service worker est enregistré sur toutes les pages (il affiche les notifications) ; l'abonnement,
  // lui, ne se fait que sur demande, depuis « Ma sécurité » (le navigateur demande alors l'autorisation).
  (function () {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    // Pages sans session (connexion…) : le navigateur se désabonne, le prochain compte devra donner son accord
    if (!$('#form-deconnexion')) {
      navigator.serviceWorker.getRegistration().then(function (reg) { return reg && reg.pushManager.getSubscription(); })
        .then(function (s) { if (s) s.unsubscribe(); }).catch(function () {});
      return;
    }
    var enregistrement = navigator.serviceWorker.register('/sw.js').catch(function () { return null; });
    var bloc = $('#push-navigateur');
    if (!bloc) return;
    var etat = $('[data-etat]', bloc), activer = $('[data-activer]', bloc), desactiver = $('[data-desactiver]', bloc);
    var jeton = document.querySelector('meta[name=csrf-token]').content;
    var envoyer = function (url, corps) {
      return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': jeton }, body: JSON.stringify(corps) })
        .then(function (r) { if (!r.ok) throw new Error('refus'); return r; });
    };
    var cle = function (b64) {
      var s = (b64 + '===='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/'), brut = atob(s), t = new Uint8Array(brut.length);
      for (var i = 0; i < brut.length; i++) t[i] = brut.charCodeAt(i);
      return t;
    };
    var afficher = function (abonne) {
      if (Notification.permission === 'denied') { etat.textContent = 'bloquées par le navigateur (autorisez-les dans les réglages du site)'; activer.hidden = desactiver.hidden = true; return; }
      etat.textContent = abonne ? 'activées' : 'désactivées';
      activer.hidden = abonne; desactiver.hidden = !abonne;
    };
    enregistrement.then(function (reg) {
      if (!reg) { etat.textContent = 'non disponibles sur ce navigateur'; return; }
      return reg.pushManager.getSubscription().then(function (s) {
        // Abonnement déjà présent : on le renvoie au serveur (il a pu être oublié, ou appartenir à un autre compte)
        if (s) envoyer('/notifications/push/abonner', s.toJSON()).catch(function () {});
        afficher(!!s);
        activer.addEventListener('click', function () {
          activer.disabled = true;
          reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cle(bloc.dataset.cle) })
            .then(function (n) { return envoyer('/notifications/push/abonner', n.toJSON()); })
            .then(function () { afficher(true); })
            .catch(function () { afficher(false); if (Notification.permission !== 'denied') etat.textContent = "l'activation a échoué, réessayez"; })
            .then(function () { activer.disabled = false; });
        });
        desactiver.addEventListener('click', function () {
          reg.pushManager.getSubscription().then(function (n) {
            if (!n) return afficher(false);
            return envoyer('/notifications/push/desabonner', { endpoint: n.endpoint }).catch(function () {}).then(function () { return n.unsubscribe(); }).then(function () { afficher(false); });
          });
        });
      });
    });
  })();

  // ---------- Déconnexion après inactivité ----------
  // L'activité est partagée entre les onglets (localStorage). Une minute avant la limite, un bandeau prévient ;
  // à la limite, le formulaire de déconnexion est envoyé. Pendant une saisie, le serveur est prévenu (GET /activite).
  (function () {
    var meta = document.querySelector('meta[name=inactivite]'); var form = $('#form-deconnexion');
    if (!meta || !form) return;
    var limite = parseInt(meta.content, 10) * 60000, CLE = 'ekenge-activite', serveur = Date.now(), bandeau = null;
    var lire = function () { try { return parseInt(localStorage.getItem(CLE), 10) || 0; } catch (e) { return 0; } };
    var derniere = Date.now();
    var noter = function () {
      derniere = Date.now(); try { localStorage.setItem(CLE, String(derniere)); } catch (e) {}
      if (bandeau) { bandeau.remove(); bandeau = null; }
      // Le serveur ne voit pas la saisie : on lui signale l'activité au plus toutes les 2 minutes
      if (derniere - serveur > 120000) { serveur = derniere; fetch('/activite', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {}); }
    };
    noter();
    ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) { addEventListener(ev, noter, { passive: true, capture: true }); });
    setInterval(function () {
      var inactif = Date.now() - Math.max(derniere, lire());
      if (inactif >= limite) { form.querySelector('[name=inactif]').value = '1'; form.submit(); return; }
      if (inactif >= limite - 60000 && !bandeau) {
        bandeau = document.createElement('div'); bandeau.className = 'toast'; bandeau.setAttribute('role', 'alert');
        bandeau.textContent = 'Sans activité de votre part, vous serez déconnecté dans une minute. Touchez l’écran ou une touche pour rester connecté.';
        ($('.toasts') || document.body).appendChild(bandeau);
      }
    }, 15000);
  })();

  // ---------- Raccourcis de date ----------
  var iso = function (d) { var m = d.getMonth() + 1, j = d.getDate(); return d.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (j < 10 ? '0' : '') + j; };
  var lisible = function (v) { if (!v) return ''; var p = v.split('-'); var d = new Date(+p[0], +p[1] - 1, +p[2]); return d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).replace(/^./, function (c) { return c.toUpperCase(); }); };
  $$('input[type=date][data-raccourcis]').forEach(function (input) {
    var mode = input.getAttribute('data-raccourcis') || 'passe';
    var options = mode === 'futur' ? [['Demain', 1], ['Dans 3 jours', 3], ['Dans 1 semaine', 7]] : [["Aujourd'hui", 0], ['Hier', -1], ['Avant-hier', -2]];
    var bloc = document.createElement('span'); bloc.className = 'raccourcis-date';
    var texte = document.createElement('span'); texte.className = 'date-lisible';
    var boutons = options.map(function (o) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = o[0];
      var d = new Date(); d.setDate(d.getDate() + o[1]); b.dataset.date = iso(d);
      b.addEventListener('click', function () { input.value = b.dataset.date; input.dispatchEvent(new Event('change', { bubbles: true })); });
      bloc.appendChild(b); return b;
    });
    var maj = function () { boutons.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.date === input.value ? 'true' : 'false'); }); texte.textContent = lisible(input.value); };
    input.insertAdjacentElement('afterend', texte);
    texte.insertAdjacentElement('afterend', bloc);
    input.addEventListener('change', maj); input.addEventListener('input', maj); maj();
  });
  // Les autres champs de date affichent aussi la date en toutes lettres : « 05/12 » ne peut plus se lire 12 mai
  // sur un navigateur réglé en anglais. Les filtres des listes (formulaires GET), plus compacts, n'en ont pas besoin.
  $$('input[type=date]:not([data-raccourcis])').forEach(function (input) {
    if (input.closest('form[method=get], form:not([method])')) return;
    var texte = document.createElement('span'); texte.className = 'date-lisible';
    input.insertAdjacentElement('afterend', texte);
    var maj = function () { texte.textContent = lisible(input.value); };
    input.addEventListener('change', maj); input.addEventListener('input', maj); maj();
  });

  // ---------- Statut enregistré dès qu'il est choisi (liste des tâches d'un projet) ----------
  // Pas de bouton « OK » : le choix part aussitôt ; en cas de refus, l'ancien statut revient avec l'explication.
  $$('select[data-enregistrer]').forEach(function (choix) {
    var avant = choix.value, form = choix.form;
    var etat = document.createElement('span'); etat.className = 'note etat-enregistrement'; etat.setAttribute('aria-live', 'polite');
    choix.insertAdjacentElement('afterend', etat);
    choix.addEventListener('change', function () {
      var corps = new FormData(form);
      etat.textContent = 'Enregistrement…'; etat.style.color = ''; choix.disabled = true;
      var jeton = (document.querySelector('meta[name="csrf-token"]') || {}).content;
      fetch(form.action, { method: 'POST', body: corps, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': jeton, 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (res) {
          if (!res.ok) throw new Error((res.d.errors && Object.values(res.d.errors)[0][0]) || res.d.message || 'Changement refusé.');
          avant = choix.value; etat.textContent = '✓ Enregistré';
          setTimeout(function () { if (etat.textContent === '✓ Enregistré') etat.textContent = ''; }, 2500);
        })
        .catch(function (e) { choix.value = avant; etat.textContent = e.message; etat.style.color = '#B42318'; })
        .then(function () { choix.disabled = false; });
    });
  });
})();

// Pipeline : glisser une carte d'une colonne à l'autre change l'étape de l'opportunité
(function () {
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };
  // ---------- Champs chiffrés : ce que l'application a compris, avant l'enregistrement ----------
  // Une saisie ambiguë (« 1.500 ») ou illisible bloque l'envoi du formulaire avec un message clair ;
  // un grand nombre est réaffiché lisiblement (« Montant compris : 1 500,00 ») pour éviter l'erreur d'un facteur 1 000.
  $$('input[inputmode="decimal"]').forEach(function (champ) {
    var quantite = /quantit|heures|seuil/.test(champ.name || '');
    var aide = document.createElement('small');
    aide.className = 'lu'; aide.hidden = true; aide.setAttribute('aria-live', 'polite');
    champ.insertAdjacentElement('afterend', aide);
    var maj = function () {
      var l = window.lireNombre(champ.value, !quantite);
      champ.setCustomValidity(l.erreur || '');
      champ.classList.toggle('invalide', !!l.erreur);
      if (l.erreur) { aide.textContent = l.erreur; aide.className = 'lu erreur'; aide.hidden = false; return; }
      var montrer = !l.vide && (Math.abs(l.n) >= 1000 || /[.,].*[.,]|\s/.test(champ.value.trim()));
      aide.className = 'lu'; aide.hidden = !montrer;
      if (montrer) aide.textContent = (quantite ? 'Quantité comprise : ' : 'Montant compris : ') + l.n.toLocaleString('fr-FR', { minimumFractionDigits: quantite ? 0 : 2, maximumFractionDigits: 3 });
    };
    champ.addEventListener('input', maj);
    maj();
  });

  // ---------- Facture fournisseur : écart avec le montant attendu, affiché pendant la saisie ----------
  $$('form[data-attendu]').forEach(function (f) {
    var attendu = parseFloat(f.dataset.attendu) || 0, devise = f.dataset.devise || '';
    var montant = f.elements.namedItem('montant'), msg = f.querySelector('[data-ecart]'), motif = f.elements.namedItem('motif_ecart');
    if (!montant || !msg || !motif) return;
    var maj = function () {
      var l = window.lireNombre(montant.value), v = l.erreur || l.vide ? NaN : l.n;
      var ecart = isNaN(v) ? 0 : v - attendu;
      var hors = !isNaN(v) && Math.abs(ecart) > Math.max(0.01, attendu * 0.005);
      msg.hidden = !hors;
      motif.required = hors;
      if (hors) msg.textContent = (ecart > 0 ? 'Supérieur' : 'Inférieur') + ' de ' + Math.abs(ecart).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + devise + ' au montant attendu : précisez le motif ci-dessous.';
    };
    montant.addEventListener('input', maj); maj();
  });

  // ---------- Lignes en nombre illimité (factures, devis, bons de commande) ----------
  // <table data-lignes> + <template data-modele> (« __i__ » remplacé par un numéro) : bouton « Ajouter une ligne »,
  // une ligne vide s'ajoute dès qu'on écrit dans la dernière, ✕ pour retirer, total recalculé en direct.
  $$('table[data-lignes]').forEach(function (table) {
    var corps = table.tBodies[0];
    var modele = (table.closest('.defile') || table).parentNode.querySelector('template[data-modele]') || document.querySelector('template[data-modele="' + table.id + '"]');
    if (!corps || !modele) return;
    var form = table.closest('form');
    var suivant = 0;
    $$('[name^="lignes["]', corps).forEach(function (c) { var m = c.name.match(/^lignes\[(\d+)\]/); if (m) suivant = Math.max(suivant, +m[1] + 1); });
    var nombre = function (v) { var l = window.lireNombre(v, false); return l.erreur ? 0 : l.n; };
    var format = function (n) { return n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var champ = function (tr, nom) { return tr.querySelector('[name$="[' + nom + ']"]'); };
    var remplie = function (tr) { return $$('input, select, textarea', tr).some(function (c) { return c.type !== 'hidden' && !/\[quantite\]$/.test(c.name) && c.value.trim() !== ''; }); };
    var calculer = function () {
      var ht = 0, n = 0;
      $$('tr', corps).forEach(function (tr) {
        var q = champ(tr, 'quantite'), p = champ(tr, 'prix'), cel = tr.querySelector('[data-montant]');
        var m = q && p ? nombre(q.value || 1) * nombre(p.value) : 0;
        if (cel) cel.textContent = m ? format(m) : '';
        if (remplie(tr)) { ht += m; n++; }
      });
      var remise = form && form.elements.namedItem('remise_pct') ? nombre(form.elements.namedItem('remise_pct').value) : 0;
      var taxe = form && form.elements.namedItem('taxe_pct') ? nombre(form.elements.namedItem('taxe_pct').value) : 0;
      var net = ht * (1 - remise / 100), ttc = net * (1 + taxe / 100);
      var poser = function (cle, val) { $$('[data-total="' + cle + '"]').forEach(function (e) { e.textContent = val; }); };
      poser('nombre', n + ' ligne' + (n > 1 ? 's' : ''));
      poser('ht', format(ht)); poser('net', format(net)); poser('taxe', format(ttc - net)); poser('ttc', format(ttc));
    };
    var ajouter = function (focus) {
      var tmp = document.createElement('tbody');
      tmp.innerHTML = modele.innerHTML.replace(/__i__/g, String(suivant++));
      var tr = tmp.querySelector('tr');
      corps.appendChild(tr);
      if (focus) { var c = tr.querySelector('input:not([type=hidden]), select'); if (c) c.focus(); }
      return tr;
    };
    table.addEventListener('input', function (e) {
      var tr = e.target.closest('tr');
      if (tr && tr === corps.lastElementChild && remplie(tr)) ajouter(false);
      calculer();
    });
    table.addEventListener('change', calculer);
    table.addEventListener('click', function (e) {
      var b = e.target.closest('[data-retirer-ligne]');
      if (!b) return;
      var tr = b.closest('tr');
      if (corps.rows.length > 1) tr.remove(); else $$('input, select', tr).forEach(function (c) { c.value = /\[quantite\]$/.test(c.name) ? '1' : ''; });
      calculer();
    });
    $$('[data-ajouter-ligne="' + table.id + '"]').forEach(function (b) { b.addEventListener('click', function () { ajouter(true); calculer(); }); });
    if (form) ['remise_pct', 'taxe_pct'].forEach(function (n) { var c = form.elements.namedItem(n); if (c) c.addEventListener('input', calculer); });
    // Un choix dans le catalogue (service, article) reprend sa désignation et son prix si les cases sont vides
    table.addEventListener('change', function (e) {
      var opt = e.target.tagName === 'SELECT' ? e.target.selectedOptions[0] : null;
      if (!opt || !opt.dataset.designation) return;
      var tr = e.target.closest('tr'), d = champ(tr, 'designation'), p = champ(tr, 'prix');
      if (d && !d.value) d.value = opt.dataset.designation;
      if (p && !p.value && opt.dataset.prix) p.value = opt.dataset.prix;
      if (tr === corps.lastElementChild) ajouter(false);
      calculer();
    });
    calculer();
  });

  var pipeline = document.querySelector('[data-pipeline]');
  if (!pipeline) return;
  var jeton = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  var dialogue = document.getElementById('dialogue-etape');
  var carte = null;

  pipeline.addEventListener('dragstart', function (e) {
    carte = e.target.closest('[data-opportunite]');
    if (!carte) return;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', carte.dataset.opportunite);
    carte.classList.add('en-deplacement');
  });
  pipeline.addEventListener('dragend', function () {
    if (carte) carte.classList.remove('en-deplacement');
    pipeline.querySelectorAll('.cible').forEach(function (c) { c.classList.remove('cible'); });
  });
  pipeline.addEventListener('dragover', function (e) {
    var col = e.target.closest('[data-etape]');
    if (!carte || !col || col.contains(carte)) return;
    e.preventDefault();
    pipeline.querySelectorAll('.cible').forEach(function (c) { if (c !== col) c.classList.remove('cible'); });
    col.classList.add('cible');
  });
  pipeline.addEventListener('drop', function (e) {
    var col = e.target.closest('[data-etape]');
    if (!carte || !col || col.contains(carte)) return;
    e.preventDefault();
    col.classList.remove('cible');
    var etape = col.dataset.etape, id = carte.dataset.opportunite, titre = carte.dataset.titre;
    if (etape === 'Gagné' || etape === 'Perdu') {
      // Étapes de clôture : on demande confirmation (et le motif si l'opportunité est perdue)
      dialogue.querySelector('h2').textContent = etape === 'Gagné' ? 'Marquer comme gagnée ?' : 'Marquer comme perdue ?';
      dialogue.querySelector('[data-texte]').textContent = etape === 'Gagné'
        ? '« ' + titre + ' » : le prospect deviendra client et le projet sera créé avec ses jalons de facturation.'
        : '« ' + titre + ' » sera clôturée. Indiquez pourquoi, pour vos rapports commerciaux.';
      dialogue.querySelector('[data-motif]').hidden = etape !== 'Perdu';
      dialogue.returnValue = '';
      dialogue.onclose = function () {
        if (dialogue.returnValue === 'confirmer') envoyer(id, etape, dialogue.querySelector('[name=motif_perte]').value);
      };
      dialogue.showModal();
    } else {
      envoyer(id, etape, null);
    }
  });

  function envoyer(id, etape, motif) {
    var corps = new FormData();
    corps.append('etape', etape);
    if (motif) corps.append('motif_perte', motif);
    fetch('/opportunites/' + id + '/etape', { method: 'POST', body: corps, headers: { 'X-CSRF-TOKEN': jeton, 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error((res.d && (res.d.message || (res.d.errors && Object.values(res.d.errors)[0][0]))) || 'Changement refusé.');
        window.location.reload();
      })
      .catch(function (err) {
        var aide = document.getElementById('aide-glisser');
        aide.textContent = err.message || 'Le changement d\'étape a échoué. Réessayez depuis la fiche de l\'opportunité.';
        aide.style.color = '#B42318';
      });
  }
})();

// ---------- Facture : échéance calculée selon le délai de paiement du client ----------
// Bloc à part : le bloc du pipeline s'arrête tôt sur les autres pages.
// Recalculée quand on change de client ou de date, tant que l'utilisateur ne l'a pas modifiée lui-même.
(function () {
  var $ = function (sel, el) { return (el || document).querySelector(sel); };
  var client = $('[data-delai-client]'), echeance = $('[data-echeance]');
  if (!client || !echeance) return;
  var date = $('input[name="date"]', client.form), note = $('[data-delai-note]', client.form), touchee = false;
  echeance.addEventListener('input', function () { touchee = true; });
  var maj = function () {
    var opt = client.options[client.selectedIndex], delai = opt && opt.dataset.delai;
    if (!delai || !date || !date.value) return;
    if (note) note.textContent = 'Délai de paiement du client : ' + delai + ' jours';
    if (touchee) return;
    var d = new Date(date.value + 'T12:00:00'); d.setDate(d.getDate() + parseInt(delai, 10));
    echeance.value = d.toISOString().slice(0, 10);
  };
  client.addEventListener('change', maj);
  if (date) date.addEventListener('change', maj);
})();

// Messagerie (bloc à part : le bloc précédent s'arrête tôt sur les pages sans pipeline)
// Envoi sans rechargement, vocaux, photos collées ou glissées, réactions, sondages, lecteur audio, mise à jour en direct.
(function () {
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };
  var $ = function (sel, el) { return (el || document).querySelector(sel); };
  var racine = $('[data-messagerie]');
  if (!racine) return;
  var fil = $('.fil-conv[data-etat]', racine), zone = $('[data-fil]', racine), liste = $('[data-liste-conv]', racine);
  var basBouton = $('[data-aller-bas]', racine);
  var principal = $('.fil-conv-saisie [data-saisie-message]', racine);
  var fin = function () { zone.style.scrollBehavior = 'auto'; zone.scrollTop = zone.scrollHeight; zone.style.scrollBehavior = ''; };
  var enBas = function () { return zone.scrollHeight - zone.scrollTop - zone.clientHeight < 120; };
  var tactile = window.matchMedia && matchMedia('(hover: none)').matches;
  // La messagerie occupe toute la hauteur visible, sous la barre du haut
  var caler = function () {
    var h = window.innerHeight - (racine.getBoundingClientRect().top + window.scrollY) - 16;
    racine.style.height = Math.max(460, h) + 'px';
    // Retire ce qui dépasse encore (marges du bas de la page) : la page elle-même ne défile pas
    var trop = document.documentElement.scrollHeight - window.innerHeight;
    if (trop > 0 && h - trop >= 460) racine.style.height = (h - trop) + 'px';
  };
  caler(); window.addEventListener('resize', caler);

  // Position de départ : message visé par l'adresse, « Nouveaux messages », sinon en bas
  var ancre = location.hash && document.getElementById(location.hash.slice(1));
  var nouveaux = document.getElementById('nouveaux');
  // Défile seulement le fil (jamais la page) jusqu'à un élément
  var viser = function (el, part) { var y = 0, n = el; while (n && n !== zone) { y += n.offsetTop; n = n.offsetParent; } zone.style.scrollBehavior = 'auto'; zone.scrollTop = y - zone.clientHeight * (part || 0); zone.style.scrollBehavior = ''; };
  if (ancre && zone.contains(ancre)) viser(ancre, 0.3); else if (nouveaux) viser(nouveaux, 0.1); else fin();
  var enAttente = false;
  if (basBouton) basBouton.addEventListener('click', function () {
    basBouton.hidden = true;
    if (enAttente) { enAttente = false; actualiser({ bas: true }); } else zone.scrollTo({ top: zone.scrollHeight, behavior: 'smooth' });
  });
  zone.addEventListener('scroll', function () { if (enBas() && basBouton) basBouton.hidden = true; });

  // Téléphone : retour à la liste sans recharger
  var retour = $('[data-retour-liste]', racine);
  if (retour) retour.addEventListener('click', function (e) { e.preventDefault(); racine.classList.remove('sur-fil'); });

  // Filtre des conversations et des collègues
  var filtrer = function (champ, sel) {
    champ.addEventListener('input', function () {
      var q = champ.value.trim().toLowerCase();
      $$(sel).forEach(function (el) { el.hidden = q && (el.dataset.nom || '').indexOf(q) === -1; });
    });
  };
  var fc = $('[data-filtre-conv]'); if (fc) filtrer(fc, '[data-liste-conv] .conv');
  var fp = $('[data-filtre-personnes]'); if (fp) filtrer(fp, '#nouveau-prive .choix-personne');

  // ---------- Mise à jour des morceaux de page (liste, fil) d'après une page reçue ----------
  var version = fil.dataset.version;
  var appliquer = function (html, opts) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var nf = doc.querySelector('[data-fil]'), nl = doc.querySelector('[data-liste-conv]'), nfil = doc.querySelector('.fil-conv[data-etat]');
    if (!nf) return false;
    var etaitEnBas = enBas(), haut = zone.scrollTop;
    // On garde ouvertes les réponses en cours d'écriture
    var ouverts = $$('details[data-repondre][open]', zone).map(function (d) { return d.closest('.annonce').id; });
    zone.innerHTML = nf.innerHTML;
    ouverts.forEach(function (id) { var a = document.getElementById(id); var d = a && $('details[data-repondre]', a); if (d) d.open = true; });
    if (nl && liste) { var filtre = fc && fc.value; liste.innerHTML = nl.innerHTML; if (filtre) fc.dispatchEvent(new Event('input')); }
    if (nfil) version = fil.dataset.version = nfil.dataset.version;
    preparerSaisies(zone);
    if (opts && opts.bas) fin(); else if (etaitEnBas) fin(); else { zone.style.scrollBehavior = 'auto'; zone.scrollTop = haut; zone.style.scrollBehavior = ''; if (opts && opts.nouveau && basBouton) basBouton.hidden = false; }
    var pastille = doc.querySelector('.menu a[href="/messagerie"] .pastille'), ici = document.querySelector('.menu a[href="/messagerie"]');
    if (ici) { var p = ici.querySelector('.pastille'); if (p) p.remove(); if (pastille) ici.appendChild(pastille.cloneNode(true)); }
    return doc;
  };
  var occupe = function () {
    return $$('[data-saisie-message]', zone).some(function (f) { var t = $('textarea', f); return (t && (t.value.trim() || document.activeElement === t)) || f.classList.contains('enregistre') || f.classList.contains('a-contenu'); });
  };
  var actualiser = function (opts) {
    return fetch(location.pathname, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : null; }).then(function (h) { if (h) appliquer(h, opts); });
  };

  // ---------- Envoi des formulaires sans recharger (message, réaction, vote, clôture) ----------
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f.matches('[data-messagerie] form[data-ajax]') || !window.fetch || !window.FormData) return;
    e.preventDefault();
    var saisie = f.matches('[data-saisie-message]');
    if (saisie && !aDuContenu(f)) return;
    var boutons = $$('button[type=submit]', f); boutons.forEach(function (b) { b.disabled = true; });
    if (saisie) f.classList.add('envoi');
    fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) {
        if (r.status === 419 || r.status === 403) { f.submit(); return null; }
        return r.text();
      })
      .then(function (h) {
        if (!h) return;
        var cle = saisie ? f.dataset.cle : null;
        var doc = appliquer(h, { bas: saisie && !f.closest('[data-fil]') });
        if (!saisie || !doc) return;
        var erreur = doc.querySelector('[data-saisie-message][data-cle="' + cle + '"] [data-erreurs] .message');
        var cible = cle === 'fil' ? principal : $('[data-saisie-message][data-cle="' + cle + '"]', zone);
        if (!cible) return;
        var boite = $('[data-erreurs]', cible); boite.innerHTML = '';
        if (erreur) { boite.appendChild(erreur.cloneNode(true)); return; }
        vider(cible);
        if (cle !== 'fil') { var d = cible.closest('details'); if (d) d.open = true; var t = $('textarea', cible); if (t) t.focus(); }
      })
      .catch(function () { f.submit(); })
      .then(function () { boutons.forEach(function (b) { b.disabled = false; }); f.classList.remove('envoi'); });
  });

  // ---------- Zone d'écriture ----------
  var aDuContenu = function (f) {
    var t = $('textarea', f), fi = $('[data-fichier]', f), vo = $('[data-vocal-fichier]', f), li = $('input[name=lien]', f);
    return !!((t && t.value.trim()) || (fi && fi.files.length) || (vo && vo.files.length) || (li && li.value));
  };
  var majEtat = function (f) { f.classList.toggle('a-contenu', aDuContenu(f)); };
  var ajuster = function (t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight, 180) + 'px'; };
  var vider = function (f) {
    var t = $('textarea', f); if (t) { t.value = ''; ajuster(t); }
    $$('input[type=file]', f).forEach(function (i) { i.value = ''; });
    var li = $('input[name=lien]', f); if (li) { li.value = ''; $('input[name=lien_titre]', f).value = ''; var s = $('.choix-distant-saisie', f); if (s) s.value = ''; }
    var lf = $('[data-fiche-ligne]', f); if (lf) lf.hidden = true;
    var j = $('[data-jointes]', f); j.innerHTML = ''; j.hidden = true;
    var du = $('[data-vocal-duree-champ]', f); if (du) du.value = '';
    majEtat(f);
  };
  var placer = function (f, fichier) {
    var cible = $('[data-fichier]', f);
    try { var dt = new DataTransfer(); dt.items.add(fichier); cible.files = dt.files; } catch (e) { return; }
    var j = $('[data-jointes]', f); j.innerHTML = ''; j.hidden = false;
    var puce = document.createElement('span'); puce.className = 'jointe';
    if (/^image\//.test(fichier.type)) { var img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(fichier); puce.appendChild(img); }
    else { var ic = document.createElement('span'); ic.className = 'jointe-icone'; ic.textContent = '📄'; puce.appendChild(ic); }
    var nom = document.createElement('span'); nom.textContent = fichier.name + ' · ' + (fichier.size > 1048576 ? (fichier.size / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(fichier.size / 1024)) + ' Ko'); puce.appendChild(nom);
    var x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Retirer ' + fichier.name); x.innerHTML = '&times;';
    x.addEventListener('click', function () { cible.value = ''; j.innerHTML = ''; j.hidden = true; majEtat(f); });
    puce.appendChild(x); j.appendChild(puce);
    if (fichier.size > 10485760) { var b = $('[data-erreurs]', f); b.innerHTML = '<div class="message danger" role="alert">Le fichier dépasse 10 Mo.</div>'; }
    majEtat(f);
    var t = $('textarea', f); if (t) t.focus({ preventScroll: true });
  };
  var preparerSaisies = function (el) {
    $$('[data-saisie-message]', el).forEach(function (f) {
      if (f.dataset.pret) return; f.dataset.pret = '1';
      f.classList.add('js');
      if (!navigator.mediaDevices || !window.MediaRecorder) f.classList.add('sans-micro');
      var t = $('textarea', f); if (t) ajuster(t);
      majEtat(f);
    });
  };
  preparerSaisies(document);

  document.addEventListener('input', function (e) {
    var f = e.target.closest && e.target.closest('[data-messagerie] [data-saisie-message]');
    if (!f) return;
    if (e.target.matches('textarea')) ajuster(e.target);
    majEtat(f);
  });
  document.addEventListener('change', function (e) {
    var f = e.target.closest && e.target.closest('[data-messagerie] [data-saisie-message]');
    if (!f) return;
    if (e.target.matches('[data-pj]') && e.target.files.length) { fermerMenus(); placer(f, e.target.files[0]); e.target.value = ''; }
    if (e.target.matches('input[name=lien]')) { $('input[name=lien_titre]', f).value = e.target.value ? $('.choix-distant-saisie', f).value : ''; majEtat(f); }
  });
  // Entrée envoie, Maj + Entrée va à la ligne (au clavier d'ordinateur)
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.matches('[data-messagerie] [data-saisie-message] textarea')) return;
    if (e.shiftKey || e.isComposing || tactile) return;
    e.preventDefault();
    e.target.form.requestSubmit();
  });
  // Coller une photo
  document.addEventListener('paste', function (e) {
    var f = e.target.closest && e.target.closest('[data-messagerie] [data-saisie-message]');
    if (!f || !e.clipboardData) return;
    var it = Array.prototype.find.call(e.clipboardData.items || [], function (i) { return i.kind === 'file'; });
    if (it) { e.preventDefault(); var fi = it.getAsFile(); placer(f, new File([fi], fi.name && fi.name !== 'image.png' ? fi.name : 'capture-' + Date.now() + '.png', { type: fi.type })); }
  });
  // Glisser un fichier sur le fil
  if (principal) {
    fil.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') > -1) { e.preventDefault(); fil.classList.add('depot-actif'); } });
    fil.addEventListener('dragleave', function (e) { if (!fil.contains(e.relatedTarget)) fil.classList.remove('depot-actif'); });
    fil.addEventListener('drop', function (e) { fil.classList.remove('depot-actif'); if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); placer(principal, e.dataTransfer.files[0]); } });
  }

  // Menu « Joindre »
  var fermerMenus = function (sauf) { $$('[data-messagerie] .menu-pj').forEach(function (m) { if (m !== sauf) { m.hidden = true; var b = m.parentNode.querySelector('[data-menu-pj]'); if (b) b.setAttribute('aria-expanded', 'false'); } }); };
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-menu-pj]');
    if (b) { var m = b.parentNode.querySelector('.menu-pj'); fermerMenus(m); m.hidden = !m.hidden; b.setAttribute('aria-expanded', m.hidden ? 'false' : 'true'); if (!m.hidden) { var p = m.querySelector('label,button'); if (p) p.focus({ preventScroll: true }); } return; }
    if (e.target.closest('.menu-pj')) { setTimeout(function () { fermerMenus(); }, 0); }
    else fermerMenus();
    var fo = e.target.closest('[data-fiche-ouvrir]');
    if (fo) { var f = fo.closest('[data-saisie-message]'), l = $('[data-fiche-ligne]', f); l.hidden = false; $('.choix-distant-saisie', l).focus(); }
    var ff = e.target.closest('[data-fiche-fermer]');
    if (ff) { var f2 = ff.closest('[data-saisie-message]'); $('[data-fiche-ligne]', f2).hidden = true; $('input[name=lien]', f2).value = ''; $('input[name=lien_titre]', f2).value = ''; $('.choix-distant-saisie', f2).value = ''; majEtat(f2); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ' ') { var l = e.target.closest && e.target.closest('.menu-pj > label'); if (l) { e.preventDefault(); l.click(); } }
    if (e.key === 'Escape') fermerMenus();
  });

  // ---------- Message vocal ----------
  var rec = null;
  var duree = function (s) { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); };
  var arreterRec = function (envoyer) {
    if (!rec) return;
    var r = rec; rec = null;
    clearInterval(r.minuterie);
    r.envoyer = envoyer;
    if (r.media.state !== 'inactive') r.media.stop(); else r.fini();
  };
  document.addEventListener('click', function (e) {
    var micro = e.target.closest('[data-messagerie] [data-micro]');
    if (micro) {
      var f = micro.closest('[data-saisie-message]');
      if (rec) return;
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (flux) {
        var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
        var type = types.filter(function (t) { return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t); })[0];
        var media = new MediaRecorder(flux, type ? { mimeType: type } : undefined), morceaux = [], debut = Date.now();
        var r = rec = { media: media, form: f, debut: debut };
        var temps = $('[data-rec-temps]', f);
        media.ondataavailable = function (ev) { if (ev.data && ev.data.size) morceaux.push(ev.data); };
        r.fini = function () {
          flux.getTracks().forEach(function (t) { t.stop(); });
          f.classList.remove('enregistre'); $('[data-enregistrement]', f).hidden = true;
          if (!r.envoyer) { majEtat(f); return; }
          var mime = (media.mimeType || 'audio/webm').split(';')[0];
          var ext = mime.indexOf('ogg') > -1 ? 'ogg' : mime.indexOf('mp4') > -1 ? 'm4a' : 'webm';
          var fichier = new File(morceaux, 'vocal-' + Date.now() + '.' + ext, { type: mime });
          var s = (Date.now() - debut) / 1000;
          if (s < 1) { majEtat(f); return; }
          try { var dt = new DataTransfer(); dt.items.add(fichier); $('[data-vocal-fichier]', f).files = dt.files; } catch (err) { return; }
          $('[data-vocal-duree-champ]', f).value = Math.round(s);
          f.requestSubmit();
          setTimeout(function () { $('[data-vocal-fichier]', f).value = ''; }, 0);
        };
        media.onstop = function () { r.fini(); };
        media.start(250);
        f.classList.add('enregistre'); $('[data-enregistrement]', f).hidden = false; temps.textContent = '0:00';
        r.minuterie = setInterval(function () {
          var s = (Date.now() - debut) / 1000; temps.textContent = duree(s);
          if (s >= 300) arreterRec(true); // 5 minutes au plus
        }, 250);
      }).catch(function () {
        var b = $('[data-erreurs]', f);
        b.innerHTML = '<div class="message danger" role="alert">Le micro n\'est pas accessible. Autorisez-le dans le navigateur (icône à gauche de l\'adresse), puis réessayez.</div>';
      });
      return;
    }
    if (e.target.closest('[data-vocal-annuler]')) arreterRec(false);
  });
  // Pendant l'enregistrement, le bouton « Envoyer » termine et envoie le vocal
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-messagerie] .saisie-rond.envoyer');
    if (b && rec && rec.form === b.form) { e.preventDefault(); arreterRec(true); }
  }, true);

  // ---------- Lecteur des messages vocaux ----------
  var enCours = null;
  var dessiner = function (v, a) {
    var total = a.duration && isFinite(a.duration) ? a.duration : parseFloat($('[data-vocal-duree]', v).dataset.total) || 0;
    var part = total ? a.currentTime / total : 0;
    var barres = $$('.vocal-onde i', v), n = Math.round(part * barres.length);
    barres.forEach(function (b, i) { b.classList.toggle('lu', i < n); });
    $('[data-vocal-duree]', v).textContent = duree(a.paused && !a.currentTime ? total : a.currentTime);
  };
  document.addEventListener('click', function (e) {
    var bouton = e.target.closest('[data-vocal-jouer]'), onde = e.target.closest('.vocal-onde');
    if (!bouton && !onde) return;
    var v = (bouton || onde).closest('[data-vocal]'), a = $('audio', v);
    if (!a.dataset.pret) {
      a.dataset.pret = '1';
      a.addEventListener('timeupdate', function () { dessiner(v, a); });
      a.addEventListener('ended', function () { v.classList.remove('joue'); a.currentTime = 0; dessiner(v, a); });
      a.addEventListener('pause', function () { v.classList.remove('joue'); });
      a.addEventListener('play', function () { v.classList.add('joue'); });
    }
    if (onde) {
      var total = a.duration && isFinite(a.duration) ? a.duration : parseFloat($('[data-vocal-duree]', v).dataset.total) || 0;
      var rect = onde.getBoundingClientRect();
      if (total && a.readyState > 0) a.currentTime = Math.max(0, Math.min(total, (e.clientX - rect.left) / rect.width * total));
      if (!a.paused) return;
    }
    if (enCours && enCours !== a) enCours.pause();
    enCours = a;
    if (a.paused) a.play().catch(function () {}); else a.pause();
  });

  // ---------- Visionneuse de photos ----------
  var vis = $('[data-visionneuse-cadre]');
  document.addEventListener('click', function (e) {
    var l = e.target.closest('[data-messagerie] [data-visionneuse]');
    if (l && vis) { e.preventDefault(); $('img', vis).src = l.href; $('img', vis).alt = ($('img', l) || {}).alt || ''; $('.visionneuse-ouvrir', vis).href = l.href; vis.hidden = false; $('[data-visionneuse-fermer]', vis).focus(); return; }
    if (vis && !vis.hidden && (e.target === vis || e.target.closest('[data-visionneuse-fermer]'))) vis.hidden = true;
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && vis && !vis.hidden) vis.hidden = true; });

  // Écran tactile : toucher un message affiche ses actions (réactions, supprimer)
  if (tactile) document.addEventListener('click', function (e) {
    if (e.target.closest('a, button, input, label, audio, .msg-actions')) return;
    var m = e.target.closest('[data-messagerie] .msg, [data-messagerie] .reponse, [data-messagerie] .annonce-tete');
    $$('.actions-ouvertes').forEach(function (x) { if (x !== m) x.classList.remove('actions-ouvertes'); });
    if (m) m.classList.toggle('actions-ouvertes');
  });

  // ---------- Panneau « Nouveau sondage » : ajouter / retirer des réponses ----------
  var opts = $('[data-options-sondage]');
  if (opts) {
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-option-ajouter]')) {
        var lignes = $$('.option-ligne', opts);
        if (lignes.length >= 10) return;
        var n = lignes[lignes.length - 1].cloneNode(true), champ = $('input', n);
        champ.value = ''; champ.required = false; champ.placeholder = 'Réponse ' + (lignes.length + 1); champ.setAttribute('aria-label', champ.placeholder);
        opts.appendChild(n); champ.focus();
      }
      var r = e.target.closest('[data-option-retirer]');
      if (r && $$('.option-ligne', opts).length > 2) r.closest('.option-ligne').remove();
    });
  }

  // ---------- Mise à jour en direct : toutes les 8 s, si quelque chose a changé dans le fil ----------
  setInterval(function () {
    if (document.hidden || rec) return;
    fetch(fil.dataset.etat, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || d.version === version) return;
        if (occupe()) { enAttente = true; if (basBouton) basBouton.hidden = false; return; }
        enAttente = false;
        actualiser({ nouveau: true });
      }).catch(function () {});
  }, 8000);
})();


// Cloche : à l'ouverture de la liste, les notifications sont vues et le compteur revient à 0 (aussi sur le téléphone)
(function () {
  var cloche = document.querySelector('details.notifications[data-marquer-vues]');
  if (!cloche) return;
  cloche.addEventListener('toggle', function () {
    if (!cloche.open || !cloche.dataset.marquerVues) return;
    var url = cloche.dataset.marquerVues;
    delete cloche.dataset.marquerVues;
    var jeton = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': jeton } })
      .then(function (r) {
        if (!r.ok) return;
        var compteur = cloche.querySelector('summary .compteur');
        if (compteur) compteur.remove();
        cloche.querySelector('summary').setAttribute('aria-label', 'Notifications');
      }).catch(function () {});
  });
})();

// Réunions : filtre des collègues à inviter (masque aussi les titres de service vides)
(function () {
  document.querySelectorAll('[data-filtre-invites]').forEach(function (champ) {
    var zone = champ.closest('[data-zone-invites]');
    if (!zone) return;
    var sansAccents = function (t) { return t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    champ.addEventListener('input', function () {
      var q = sansAccents(champ.value.trim());
      var titre = null, visibles = 0, service = '';
      var fermer = function () { if (titre) titre.hidden = visibles === 0; };
      Array.prototype.forEach.call(zone.children, function (el) {
        if (el.matches('p.note')) { fermer(); titre = el; visibles = 0; service = sansAccents(el.textContent); return; }
        if (!el.matches('.choix-personne')) return;
        var montrer = !q || (service + ' ' + sansAccents(el.textContent)).indexOf(q) !== -1 || el.querySelector('input').checked;
        el.hidden = !montrer;
        if (montrer) visibles++;
      });
      fermer();
    });
    champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });
})();

// Champs conditionnels : data-quand="statut=Envoyé" (ou "statut=Envoyé|Classé") n'affiche le bloc que si le champ
// « statut » du même formulaire a l'une de ces valeurs. Les champs masqués sont désactivés : ils ne sont ni envoyés ni exigés.
(function () {
  function appliquer(form) {
    form.querySelectorAll('[data-quand]').forEach(function (bloc) {
      var regle = bloc.getAttribute('data-quand').split('='), nom = regle[0], valeurs = (regle[1] || '').split('|');
      var choisi = form.querySelector('[name="' + nom + '"]:checked') || form.querySelector('select[name="' + nom + '"], input[type=hidden][name="' + nom + '"]');
      var montrer = !!choisi && valeurs.indexOf(choisi.value) !== -1;
      bloc.hidden = !montrer;
      bloc.querySelectorAll('input, select, textarea').forEach(function (c) { c.disabled = !montrer; });
    });
  }
  document.querySelectorAll('form').forEach(function (form) {
    if (!form.querySelector('[data-quand]')) return;
    appliquer(form);
    form.addEventListener('change', function () { appliquer(form); });
  });
})();
