/*
 * Salle de réunion (site) : audio + partage d'écran, avec la bibliothèque LiveKit (public/js/bibliotheques).
 *
 * Déroulé : écran d'accueil (choix et essai du micro) → laissez-passer demandé à l'ERP (POST /reunions/{id}/jeton)
 * → connexion au serveur de conférence → mosaïque des participants, écran partagé en grand, liste des participants.
 * L'organisateur peut couper un micro, faire sortir quelqu'un et terminer la réunion pour tous (via l'ERP).
 * Aucune caméra : le laissez-passer ne l'autorise pas.
 */
(function () {
  'use strict';
  var LK = window.LivekitClient;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var donnees = JSON.parse($('#donnees-reunion').textContent);
  var jetonCsrf = $('meta[name="csrf-token"]').content;

  var room = null;            // salle LiveKit en cours
  var debutConnexion = null;  // pour le chronomètre
  var chrono = null;
  var quitteVolontairement = false;
  var ecranAffiche = null;    // identité de la personne dont l'écran est affiché en grand
  var apercuMicro = null;     // flux du micro sur l'écran d'accueil (vumètre)
  var dejaPresents = {};      // pour annoncer les arrivées
  var connecte = false;       // vrai seulement une fois entré dans la salle

  // --- Petits outils ---------------------------------------------------------------------------------------

  function initiales(nom) {
    return (nom || '?').trim().split(/\s+/).slice(0, 2).map(function (m) { return m.charAt(0).toUpperCase(); }).join('');
  }
  function texte(el, t) { if (el) el.textContent = t; }
  function toast(message, ton) {
    var zone = $('[data-toasts]');
    var t = document.createElement('div');
    t.className = 'salle-toast' + (ton ? ' ' + ton : '');
    t.textContent = message;
    zone.appendChild(t);
    // Trois messages au plus à l'écran : le plus ancien laisse la place
    while (zone.children.length > 3) zone.firstElementChild.remove();
    setTimeout(function () { t.classList.add('sortie'); }, 4200);
    setTimeout(function () { t.remove(); }, 4700);
  }
  function bandeau(message) {
    var b = $('[data-bandeau]');
    if (!message) { b.hidden = true; return; }
    b.textContent = message; b.hidden = false;
  }
  function post(url, corps) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': jetonCsrf },
      body: JSON.stringify(corps || {})
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) {
          var premiere = j && j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
          throw new Error(premiere || (j && j.message) || ('Erreur ' + r.status));
        }
        return j;
      });
    });
  }
  /** Nom affiché d'une identité de la salle (« u12 »), y compris pour les invités pas encore arrivés. */
  function nomDe(identite, nom) {
    if (nom) return nom;
    if (identite === donnees.identite_organisateur) return donnees.organisateur.nom;
    var i = (donnees.invites || []).filter(function (x) { return x.identite === identite; })[0];
    return i ? i.nom : 'Participant';
  }
  function estOrganisateur(identite) { return identite === donnees.identite_organisateur; }

  // --- Écran d'accueil : micro et vumètre -----------------------------------------------------------------

  var partageImpossible = !(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);

  function arreterApercu() {
    if (apercuMicro) { apercuMicro.flux.getTracks().forEach(function (t) { t.stop(); }); apercuMicro.contexte.close().catch(function () {}); apercuMicro = null; }
  }

  function lancerApercu(deviceId) {
    arreterApercu();
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      texte($('[data-aide-micro]'), 'Ce navigateur ne donne pas accès au micro. Utilisez Chrome, Edge, Firefox ou Safari à jour.');
      return Promise.resolve();
    }
    return navigator.mediaDevices.getUserMedia({ audio: deviceId ? { deviceId: { exact: deviceId } } : true }).then(function (flux) {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      var contexte = new Ctx();
      var analyse = contexte.createAnalyser();
      analyse.fftSize = 512;
      contexte.createMediaStreamSource(flux).connect(analyse);
      var mesures = new Uint8Array(analyse.fftSize);
      apercuMicro = { flux: flux, contexte: contexte };
      var barre = $('[data-vumetre]');
      (function boucle() {
        if (!apercuMicro || apercuMicro.flux !== flux) return;
        analyse.getByteTimeDomainData(mesures);
        var max = 0;
        for (var i = 0; i < mesures.length; i++) max = Math.max(max, Math.abs(mesures[i] - 128));
        barre.style.width = Math.min(100, Math.round(max / 128 * 260)) + '%';
        requestAnimationFrame(boucle);
      })();
      texte($('[data-aide-micro]'), 'Parlez : la barre bouge si le micro vous entend.');
      return remplirMicros();
    }).catch(function (e) {
      texte($('[data-aide-micro]'), e && e.name === 'NotAllowedError'
        ? 'Le navigateur bloque le micro : autorisez-le (icône à gauche de l\'adresse), puis rechargez la page. Vous pouvez aussi entrer pour écouter seulement.'
        : 'Aucun micro utilisable n\'a été trouvé. Vous pouvez entrer pour écouter seulement.');
    });
  }

  function remplirMicros() {
    return navigator.mediaDevices.enumerateDevices().then(function (liste) {
      var choix = $('[data-choix-micro]');
      var actuel = choix.value;
      var micros = liste.filter(function (d) { return d.kind === 'audioinput' && d.deviceId; });
      choix.innerHTML = '';
      micros.forEach(function (d, i) {
        var o = document.createElement('option');
        o.value = d.deviceId === 'default' ? '' : d.deviceId;
        o.textContent = d.label || ('Micro ' + (i + 1));
        choix.appendChild(o);
      });
      if (!micros.length) choix.innerHTML = '<option value="">Micro par défaut</option>';
      if (actuel) choix.value = actuel;
    });
  }

  // --- Connexion ---------------------------------------------------------------------------------------------

  function rejoindre() {
    var bouton = $('[data-rejoindre]');
    var erreur = $('[data-erreur-accueil]');
    erreur.hidden = true;
    bouton.disabled = true;
    texte(bouton, 'Connexion…');
    var deviceId = $('[data-choix-micro]').value || undefined;
    var muet = $('[data-entrer-muet]').checked;
    arreterApercu();
    quitteVolontairement = false;

    post('/reunions/' + donnees.id + '/jeton').then(function (acces) {
      room = new LK.Room({
        adaptiveStream: true,
        dynacast: true,
        audioCaptureDefaults: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, deviceId: deviceId },
        publishDefaults: { dtx: true, red: true, screenShareEncoding: LK.ScreenSharePresets.h1080fps15.encoding, screenShareSimulcastLayers: [LK.ScreenSharePresets.h720fps5] }
      });
      brancherEvenements(room);
      return room.connect(acces.url, acces.jeton).then(function () {
        // Lecture du son : autorisée car l'utilisateur vient de cliquer
        room.startAudio().catch(function () {});
        return room.localParticipant.setMicrophoneEnabled(!muet).catch(function (e) {
          toast(e && e.name === 'NotAllowedError' ? 'Micro bloqué par le navigateur : vous pouvez écouter, mais pas parler.' : 'Micro indisponible : vous pouvez écouter, mais pas parler.', 'alerte');
        });
      });
    }).then(function () {
      $('[data-accueil]').hidden = true;
      $('[data-fin]').hidden = true;
      $('[data-scene]').hidden = false;
      $('[data-commandes]').hidden = false;
      connecte = true;
      debutConnexion = Date.now();
      clearInterval(chrono);
      chrono = setInterval(majChrono, 1000);
      texte($('[data-etat-connexion]'), 'Connecté');
      dejaPresents = {};
      room.remoteParticipants.forEach(function (p) { dejaPresents[p.identity] = true; });
      tout();
    }).catch(function (e) {
      // Nettoyage de la tentative ratée : sa déconnexion ne doit pas afficher l'écran de fin
      if (room) { var ratee = room; room = null; ratee.disconnect(); }
      erreur.textContent = e && e.message ? e.message : 'Connexion à la salle impossible.';
      if (/could not establish|failed to fetch|websocket/i.test(erreur.textContent)) {
        erreur.textContent = 'Connexion au serveur de conférence impossible. Vérifiez votre connexion Internet et réessayez.';
      }
      erreur.hidden = false;
      bouton.disabled = false;
      bouton.innerHTML = '';
      bouton.appendChild(document.createTextNode('Réessayer'));
      lancerApercu($('[data-choix-micro]').value || undefined);
    });
  }

  function brancherEvenements(r) {
    var E = LK.RoomEvent;
    r.on(E.ParticipantConnected, function (p) {
      if (!dejaPresents[p.identity]) toast(nomDe(p.identity, p.name) + ' a rejoint la réunion');
      dejaPresents[p.identity] = true;
      tout();
    });
    r.on(E.ParticipantDisconnected, function (p) {
      toast(nomDe(p.identity, p.name) + ' a quitté la réunion');
      delete dejaPresents[p.identity];
      if (ecranAffiche === p.identity) ecranAffiche = null;
      tout();
    });
    r.on(E.TrackSubscribed, function (track, pub, p) {
      if (track.kind === 'audio') {
        var el = track.attach();
        el.dataset.piste = track.sid;
        $('[data-sons]').appendChild(el);
      }
      if (pub.source === LK.Track.Source.ScreenShare) {
        ecranAffiche = p.identity;
        toast(nomDe(p.identity, p.name) + ' présente son écran');
      }
      tout();
    });
    r.on(E.TrackUnsubscribed, function (track, pub, p) {
      track.detach().forEach(function (el) { el.remove(); });
      if (pub.source === LK.Track.Source.ScreenShare && ecranAffiche === p.identity) ecranAffiche = null;
      tout();
    });
    r.on(E.LocalTrackPublished, tout);
    r.on(E.LocalTrackUnpublished, function (pub) {
      if (pub.source === LK.Track.Source.ScreenShare && ecranAffiche === r.localParticipant.identity) ecranAffiche = null;
      tout();
    });
    r.on(E.TrackMuted, function (pub, p) {
      // Micro coupé par l'organisateur (et non par soi-même)
      if (p === r.localParticipant && pub.source === LK.Track.Source.Microphone && !coupureVolontaire) {
        toast('L\'organisateur a coupé votre micro. Vous pouvez le rallumer pour reprendre la parole.', 'alerte');
      }
      tout();
    });
    r.on(E.TrackUnmuted, tout);
    r.on(E.ActiveSpeakersChanged, majParole);
    r.on(E.ParticipantAttributesChanged, function (change, p) {
      if (change && change.main === '1' && p !== r.localParticipant) toast(nomDe(p.identity, p.name) + ' lève la main');
      tout();
    });
    r.on(E.ConnectionQualityChanged, function (qualite, p) {
      if (p === r.localParticipant) {
        texte($('[data-etat-connexion]'), qualite === LK.ConnectionQuality.Poor ? 'Connexion faible' : qualite === LK.ConnectionQuality.Lost ? 'Connexion perdue' : 'Connecté');
      }
      majParole();
    });
    r.on(E.Reconnecting, function () { bandeau('Connexion perdue : reconnexion en cours…'); texte($('[data-etat-connexion]'), 'Reconnexion…'); });
    r.on(E.Reconnected, function () { bandeau(null); texte($('[data-etat-connexion]'), 'Connecté'); toast('Reconnecté'); });
    r.on(E.AudioPlaybackStatusChanged, function () {
      if (!r.canPlaybackAudio) {
        bandeau('Le navigateur a mis le son en pause : touchez ici pour l\'activer.');
        $('[data-bandeau]').onclick = function () { r.startAudio().then(function () { bandeau(null); }); };
      }
    });
    r.on(E.MediaDevicesError, function () { toast('Micro indisponible : vérifiez qu\'il est branché et autorisé.', 'alerte'); });
    r.on(E.Disconnected, function (raison) { if (r === room && connecte) finDeReunion(raison); });
  }

  function finDeReunion(raison) {
    var R = LK.DisconnectReason;
    connecte = false;
    clearInterval(chrono);
    $$('[data-sons] audio').forEach(function (el) { el.remove(); });
    $('[data-scene]').hidden = true;
    $('[data-commandes]').hidden = true;
    $('[data-panneau-participants]').hidden = true;
    $('[data-accueil]').hidden = true;
    $('[data-fin]').hidden = false;
    var titre = 'Vous avez quitté la réunion', texteFin = '', revenir = true;
    if (raison === R.ROOM_DELETED) { titre = 'La réunion est terminée'; texteFin = 'L\'organisateur a terminé la réunion pour tous.'; revenir = false; }
    else if (raison === R.PARTICIPANT_REMOVED) { titre = 'Vous avez été retiré de la réunion'; texteFin = 'L\'organisateur vous a fait sortir de la salle.'; }
    else if (raison === R.DUPLICATE_IDENTITY) { titre = 'Réunion ouverte ailleurs'; texteFin = 'Vous avez rejoint cette réunion depuis un autre appareil ou un autre onglet.'; }
    else if (!quitteVolontairement) { titre = 'Connexion interrompue'; texteFin = 'La connexion au serveur de conférence a été perdue.'; }
    texte($('[data-fin-titre]'), titre);
    texte($('[data-fin-texte]'), texteFin);
    $('[data-revenir]').hidden = !revenir;
    texte($('[data-etat-connexion]'), 'Déconnecté');
    room = null;
    ecranAffiche = null;
  }

  function majChrono() {
    var s = Math.floor((Date.now() - debutConnexion) / 1000);
    var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
    texte($('[data-chrono]'), (h ? h + ':' : '') + String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0'));
  }

  // --- Affichage ---------------------------------------------------------------------------------------------

  function participants() {
    if (!room) return [];
    var liste = [room.localParticipant];
    room.remoteParticipants.forEach(function (p) { liste.push(p); });
    return liste;
  }

  function micActif(p) {
    var pub = p.getTrackPublication(LK.Track.Source.Microphone);
    return !!(pub && pub.track && !pub.isMuted);
  }

  /** Participants qui partagent leur écran. */
  function presentateurs() {
    return participants().filter(function (p) {
      var pub = p.getTrackPublication(LK.Track.Source.ScreenShare);
      return pub && pub.track && !pub.isMuted;
    });
  }

  function tout() {
    if (!room) return;
    var liste = participants();
    texte($('[data-nb-participants]'), String(liste.length));
    majPresentation();
    majMosaique(liste);
    majListe(liste);
    majCommandes();
  }

  function majPresentation() {
    var zone = $('[data-presentation]');
    var pres = presentateurs();
    if (!pres.length) {
      zone.hidden = true;
      $('[data-scene]').classList.remove('avec-ecran');
      $$('[data-video] video').forEach(function (v) { v.remove(); });
      return;
    }
    if (!ecranAffiche || !pres.some(function (p) { return p.identity === ecranAffiche; })) ecranAffiche = pres[pres.length - 1].identity;
    var p = pres.filter(function (x) { return x.identity === ecranAffiche; })[0];
    var pub = p.getTrackPublication(LK.Track.Source.ScreenShare);
    var video = $('[data-video] video');
    if (!video || video.dataset.piste !== pub.trackSid) {
      $$('[data-video] video').forEach(function (v) { v.remove(); });
      var el = pub.track.attach();
      el.dataset.piste = pub.trackSid;
      el.muted = true;   // le son éventuel de l'écran passe par sa propre piste audio
      el.setAttribute('playsinline', '');
      $('[data-video]').appendChild(el);
    }
    var moi = p === room.localParticipant;
    texte($('[data-presentateur]'), moi ? 'Vous présentez votre écran' : 'Écran de ' + nomDe(p.identity, p.name));
    var choix = $('[data-choix-ecrans]');
    choix.innerHTML = '';
    if (pres.length > 1) {
      pres.forEach(function (x) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'salle-puce' + (x.identity === ecranAffiche ? ' actif' : '');
        b.textContent = x === room.localParticipant ? 'Mon écran' : nomDe(x.identity, x.name);
        b.setAttribute('aria-pressed', x.identity === ecranAffiche ? 'true' : 'false');
        b.onclick = function () { ecranAffiche = x.identity; tout(); };
        choix.appendChild(b);
      });
    }
    zone.hidden = false;
    $('[data-scene]').classList.add('avec-ecran');
  }

  function majMosaique(liste) {
    var zone = $('[data-mosaique]');
    var vus = {};
    liste.forEach(function (p) {
      vus[p.identity] = true;
      var tuile = zone.querySelector('[data-tuile="' + CSS.escape(p.identity) + '"]');
      if (!tuile) {
        tuile = document.createElement('div');
        tuile.className = 'salle-tuile';
        tuile.dataset.tuile = p.identity;
        tuile.innerHTML = '<span class="salle-avatar"></span><span class="salle-nom"></span><span class="salle-etats"></span>';
        zone.appendChild(tuile);
      }
      var moi = p === room.localParticipant;
      var nom = nomDe(p.identity, p.name);
      texte(tuile.querySelector('.salle-avatar'), initiales(nom));
      texte(tuile.querySelector('.salle-nom'), moi ? nom + ' (vous)' : nom);
      var etats = [];
      if (estOrganisateur(p.identity)) etats.push('Organisateur');
      if (p.attributes && p.attributes.main === '1') etats.push('✋ Main levée');
      if (!micActif(p)) etats.push('Micro coupé');
      if (p.getTrackPublication(LK.Track.Source.ScreenShare)) etats.push('Présente');
      texte(tuile.querySelector('.salle-etats'), etats.join(' · '));
      tuile.classList.toggle('muet', !micActif(p));
      tuile.classList.toggle('main', !!(p.attributes && p.attributes.main === '1'));
      tuile.setAttribute('aria-label', nom + (micActif(p) ? '' : ', micro coupé') + (p.attributes && p.attributes.main === '1' ? ', main levée' : ''));
    });
    $$('[data-tuile]', zone).forEach(function (t) { if (!vus[t.dataset.tuile]) t.remove(); });
    zone.dataset.nombre = String(Math.min(liste.length, 9));
    majParole();
  }

  function majParole() {
    if (!room) return;
    participants().forEach(function (p) {
      var t = document.querySelector('[data-tuile="' + CSS.escape(p.identity) + '"]');
      if (t) t.classList.toggle('parle', p.isSpeaking && micActif(p));
      var ligne = document.querySelector('[data-ligne="' + CSS.escape(p.identity) + '"]');
      if (ligne) ligne.classList.toggle('parle', p.isSpeaking && micActif(p));
    });
  }

  function majListe(liste) {
    var ul = $('[data-liste-presents]');
    ul.innerHTML = '';
    var presents = {};
    liste.forEach(function (p) {
      presents[p.identity] = true;
      var moi = p === room.localParticipant;
      var li = document.createElement('li');
      li.dataset.ligne = p.identity;
      var nom = nomDe(p.identity, p.name);
      var statut = [];
      if (moi) statut.push('vous');
      if (estOrganisateur(p.identity)) statut.push('organisateur');
      if (p.attributes && p.attributes.main === '1') statut.push('main levée');
      li.innerHTML = '<span class="salle-avatar petit"></span><span class="salle-ligne-texte"><b></b><small></small></span><span class="salle-ligne-actions"></span>';
      texte(li.querySelector('.salle-avatar'), initiales(nom));
      texte(li.querySelector('b'), nom);
      texte(li.querySelector('small'), (micActif(p) ? 'Micro ouvert' : 'Micro coupé') + (statut.length ? ' · ' + statut.join(' · ') : ''));
      if (donnees.gere && !moi) {
        var actions = li.querySelector('.salle-ligne-actions');
        var pub = p.getTrackPublication(LK.Track.Source.Microphone);
        if (pub && !pub.isMuted) actions.appendChild(boutonModeration('Couper le micro', function () {
          return post('/reunions/' + donnees.id + '/moderer', { action: 'couper', identite: p.identity, piste: pub.trackSid }).then(function () { toast('Micro de ' + nom + ' coupé'); });
        }));
        actions.appendChild(boutonModeration('Faire sortir', function () {
          return post('/reunions/' + donnees.id + '/moderer', { action: 'retirer', identite: p.identity }).then(function () { toast(nom + ' a été retiré de la réunion'); });
        }));
      }
      ul.appendChild(li);
    });
    var absents = [{ identite: donnees.identite_organisateur, nom: donnees.organisateur.nom }].concat(donnees.invites || [])
      .filter(function (i) { return !presents[i.identite]; });
    var ula = $('[data-liste-absents]');
    ula.innerHTML = '';
    absents.forEach(function (i) {
      var li = document.createElement('li');
      li.className = 'absent';
      li.innerHTML = '<span class="salle-avatar petit"></span><span class="salle-ligne-texte"><b></b><small>Invité, pas encore arrivé</small></span>';
      texte(li.querySelector('.salle-avatar'), initiales(i.nom));
      texte(li.querySelector('b'), i.nom);
      ula.appendChild(li);
    });
    $('[data-titre-absents]').hidden = !absents.length;
  }

  function boutonModeration(libelle, action) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'salle-lien';
    b.textContent = libelle;
    b.onclick = function () {
      b.disabled = true;
      action().catch(function (e) { toast(e.message || 'Action impossible.', 'alerte'); }).then(function () { b.disabled = false; });
    };
    return b;
  }

  function majCommandes() {
    var lp = room.localParticipant;
    var micro = $('[data-micro]');
    var actif = lp.isMicrophoneEnabled;
    micro.setAttribute('aria-pressed', actif ? 'true' : 'false');
    micro.classList.toggle('coupe', !actif);
    texte(micro.querySelector('span'), actif ? 'Couper le micro' : 'Activer le micro');
    var partage = $('[data-partager]');
    var partageActif = lp.isScreenShareEnabled;
    partage.setAttribute('aria-pressed', partageActif ? 'true' : 'false');
    partage.classList.toggle('actif', partageActif);
    texte(partage.querySelector('span'), partageActif ? 'Arrêter la présentation' : 'Présenter');
    partage.hidden = partageImpossible;
    var main = $('[data-main]');
    var levee = lp.attributes && lp.attributes.main === '1';
    main.setAttribute('aria-pressed', levee ? 'true' : 'false');
    main.classList.toggle('actif', levee);
    texte(main.querySelector('span'), levee ? 'Baisser la main' : 'Lever la main');
  }

  // --- Commandes ---------------------------------------------------------------------------------------------

  var coupureVolontaire = false;
  function basculerMicro() {
    if (!room) return;
    var lp = room.localParticipant;
    coupureVolontaire = lp.isMicrophoneEnabled;
    lp.setMicrophoneEnabled(!lp.isMicrophoneEnabled).catch(function (e) {
      toast(e && e.name === 'NotAllowedError' ? 'Le navigateur bloque le micro : autorisez-le dans la barre d\'adresse.' : 'Micro indisponible.', 'alerte');
    }).then(function () { coupureVolontaire = false; tout(); });
  }

  function basculerPartage() {
    if (!room) return;
    var lp = room.localParticipant;
    var activer = !lp.isScreenShareEnabled;
    var autres = presentateurs().filter(function (p) { return p !== lp; });
    if (activer && autres.length && !window.confirm(nomDe(autres[0].identity, autres[0].name) + ' présente déjà son écran. Présenter le vôtre aussi ?')) return;
    lp.setScreenShareEnabled(activer, { audio: true, contentHint: 'detail', selfBrowserSurface: 'exclude', surfaceSwitching: 'include', resolution: { width: 1920, height: 1080, frameRate: 15 } })
      .then(function () { if (activer) { ecranAffiche = lp.identity; toast('Vous présentez votre écran à tous les participants.'); } tout(); })
      .catch(function (e) {
        if (e && e.name === 'NotAllowedError') return;   // fenêtre de choix fermée sans partager
        toast('Partage d\'écran impossible : ' + (e && e.message ? e.message : 'refusé par le navigateur.'), 'alerte');
      });
  }

  function basculerMain() {
    if (!room) return;
    var lp = room.localParticipant;
    var levee = lp.attributes && lp.attributes.main === '1';
    lp.setAttributes({ main: levee ? '' : '1' }).then(tout).catch(function () { toast('Action impossible pour le moment.', 'alerte'); });
  }

  function quitter() {
    quitteVolontairement = true;
    if (room) room.disconnect();
  }

  function terminer() {
    var d = $('#confirmation-salle');
    d.returnValue = '';
    d.showModal();
    d.addEventListener('close', function surFermeture() {
      d.removeEventListener('close', surFermeture);
      if (d.returnValue !== 'oui') return;
      quitteVolontairement = true;
      post('/reunions/' + donnees.id + '/terminer').then(function () {
        // Le serveur ferme la salle : la déconnexion « réunion terminée » arrive d'elle-même ; à défaut on part
        setTimeout(function () { if (room) { room.disconnect(); window.location.href = '/reunions/' + donnees.id; } }, 3000);
      }).catch(function (e) { toast(e.message || 'Impossible de terminer la réunion.', 'alerte'); });
    });
  }

  function basculerParticipants() {
    var p = $('[data-panneau-participants]');
    p.hidden = !p.hidden;
    $$('[data-basculer-participants]').forEach(function (b) { b.setAttribute('aria-expanded', p.hidden ? 'false' : 'true'); });
  }

  function pleinEcran() {
    var v = $('[data-video]');
    if (document.fullscreenElement) document.exitFullscreen();
    else if (v.requestFullscreen) v.requestFullscreen().catch(function () {});
  }

  // --- Démarrage ---------------------------------------------------------------------------------------------

  if (!LK) {
    texte($('[data-aide-micro]'), 'La salle n\'a pas pu se charger. Rechargez la page.');
    return;
  }
  if (!donnees.configuree) {
    var err = $('[data-erreur-accueil]');
    err.textContent = 'La salle de réunion n\'est pas encore configurée sur le serveur. Prévenez l\'administrateur (réglages LiveKit).';
    err.hidden = false;
    $('[data-rejoindre]').disabled = true;
  }
  if (partageImpossible) $('[data-partager]').hidden = true;

  $('[data-rejoindre]').addEventListener('click', rejoindre);
  $('[data-choix-micro]').addEventListener('change', function (e) { lancerApercu(e.target.value || undefined); });
  $('[data-micro]').addEventListener('click', basculerMicro);
  $('[data-partager]').addEventListener('click', basculerPartage);
  $('[data-main]').addEventListener('click', basculerMain);
  $('[data-quitter]').addEventListener('click', quitter);
  var bt = $('[data-terminer]'); if (bt) bt.addEventListener('click', terminer);
  $$('[data-basculer-participants]').forEach(function (b) { b.addEventListener('click', basculerParticipants); });
  $('[data-plein-ecran]').addEventListener('click', pleinEcran);
  $('[data-revenir]').addEventListener('click', function () {
    $('[data-fin]').hidden = true;
    $('[data-accueil]').hidden = false;
    var b = $('[data-rejoindre]'); b.disabled = false; b.textContent = 'Rejoindre la réunion';
    lancerApercu($('[data-choix-micro]').value || undefined);
  });
  // Raccourci : touche M pour couper ou rallumer le micro (hors champ de saisie)
  document.addEventListener('keydown', function (e) {
    if (!room || e.ctrlKey || e.metaKey || e.altKey || /input|textarea|select/i.test(e.target.tagName)) return;
    if (e.key === 'm' || e.key === 'M') { e.preventDefault(); basculerMicro(); }
  });
  // Fermer l'onglet : on quitte proprement la salle
  window.addEventListener('pagehide', function () { if (room) { quitteVolontairement = true; room.disconnect(); } });
  if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) navigator.mediaDevices.addEventListener('devicechange', function () { remplirMicros().catch(function () {}); });

  lancerApercu();
})();
