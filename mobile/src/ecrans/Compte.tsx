// Mon compte : identité, mot de passe, connexion par empreinte, saisies hors ligne en attente, déconnexion.
import React, { useEffect, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { api, EnAttente, fileAttente, retirerEnAttente, Session, synchroniser, pluriel } from '../api';
import { activerNotifications, etatNotifications, EtatNotifications } from '../notifications';
import { activerEmpreinte, compteEmpreinte, desactiverEmpreinte, empreinteDisponible } from '../empreinte';
import { Badge, Bouton, C, Carte, Champ, Icone, Message, NomIcone, Note, P, T, Titre } from '../ui';

/** Initiales d'un nom (deux lettres au plus). */
const initiales = (nom: string) => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]!.toUpperCase()).join('');

/** Écran « Mon compte ». */
export default function Compte({ session, onDeconnexion, onMessage, version }: { session: Session; onDeconnexion: () => void; onMessage: (m: string) => void; version: number }) {
  const [file, setFile] = useState<EnAttente[]>([]);
  const [charge, setCharge] = useState(false);
  useEffect(() => { fileAttente().then(setFile); }, [version]);
  // Connexion par empreinte : proposée si le téléphone a un lecteur et une empreinte enregistrée
  const [empreinte, setEmpreinte] = useState<'indisponible' | 'active' | 'inactive'>('indisponible');
  const [chargeEmpreinte, setChargeEmpreinte] = useState(false);
  const lireEmpreinte = async () => {
    if (!(await empreinteDisponible())) return setEmpreinte('indisponible');
    const c = await compteEmpreinte();
    setEmpreinte(c && c.email === session.utilisateur.email ? 'active' : 'inactive');
  };
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(() => { lireEmpreinte(); }, []);

  // Changement de mot de passe : ce téléphone reste connecté, les autres appareils sont déconnectés
  const [mdp, setMdp] = useState<{ ouvert: boolean; actuel: string; nouveau: string; confirme: string; erreur: string; charge: boolean }>(
    { ouvert: false, actuel: '', nouveau: '', confirme: '', erreur: '', charge: false });
  const changerMdp = (champ: Partial<typeof mdp>) => setMdp((m) => ({ ...m, ...champ }));
  async function enregistrerMdp() {
    if (!mdp.actuel || !mdp.nouveau) return changerMdp({ erreur: 'Renseignez le mot de passe actuel et le nouveau.' });
    if (mdp.nouveau !== mdp.confirme) return changerMdp({ erreur: 'Les deux nouveaux mots de passe ne sont pas identiques.' });
    changerMdp({ charge: true, erreur: '' });
    try {
      const r: { message: string } = await api.post('/mot-de-passe', { actuel: mdp.actuel, password: mdp.nouveau, password_confirmation: mdp.confirme });
      // Le serveur a retiré les clés d'empreinte : on l'oublie aussi sur ce téléphone
      if (empreinte === 'active') await desactiverEmpreinte();
      // Les notifications des téléphones ont été retirées : celui-ci se réinscrit aussitôt
      activerNotifications().then(setNotif).catch(() => {});
      setMdp({ ouvert: false, actuel: '', nouveau: '', confirme: '', erreur: '', charge: false });
      onMessage(r.message + (empreinte === 'active' ? ' Réactivez la connexion par empreinte si vous le souhaitez.' : ''));
      lireEmpreinte();
    } catch (e) { changerMdp({ charge: false, erreur: e instanceof Error ? e.message : String(e) }); }
  }
  async function basculerEmpreinte() {
    setChargeEmpreinte(true);
    try {
      if (empreinte === 'active') { await desactiverEmpreinte(); onMessage('Connexion par empreinte désactivée sur ce téléphone.'); }
      else { await desactiverEmpreinte(); await activerEmpreinte(session); onMessage('Connexion par empreinte activée.'); }
    } catch (e) { onMessage(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setChargeEmpreinte(false); lireEmpreinte(); }
  }
  const u = session.utilisateur;

  // Notifications dans la barre du téléphone : état, nouvel essai, notification de test
  const [notif, setNotif] = useState<EtatNotifications | null>(() => etatNotifications().etat);
  const [chargeNotif, setChargeNotif] = useState<string | null>(null);
  async function reessayerNotifications() {
    setChargeNotif('activer');
    const e = await activerNotifications();
    setNotif(e); setChargeNotif(null);
    if (e === 'active') onMessage('Notifications activées sur ce téléphone.');
  }
  async function essaiNotification() {
    setChargeNotif('essai');
    try {
      // Le serveur attend la réponse de Google (quelques secondes) : « probleme » explique un refus
      const r: { appareils: number; probleme?: string | null } = await api.post('/notifications/essai');
      onMessage(r.probleme ? r.probleme
        : r.appareils ? 'Notification d\'essai remise : elle doit apparaître dans la barre de notifications, même application fermée.'
          : 'Aucun appareil enregistré : touchez d\'abord « Activer ».');
    } catch (e) { onMessage(e instanceof Error ? e.message : 'Envoi impossible.'); }
    finally { setChargeNotif(null); }
  }
  const TEXTE_NOTIF: Record<EtatNotifications, [string, 'ok' | 'danger' | 'alerte' | 'neutre', string]> = {
    active: ['Activées', 'ok', 'Les relances, tâches et rappels du programme s\'affichent dans la barre de notifications du téléphone, même application fermée.'],
    refusee: ['Refusées', 'danger', 'Le téléphone bloque les notifications d\'Ekenge Pilote. Ouvrez les réglages, puis autorisez les notifications.'],
    non_configuree: ['Non disponibles', 'danger', 'Cette version de l\'application n\'est pas reliée au service de notifications de Google. Il faut l\'installer à nouveau une fois ce service configuré (voir le guide de déploiement).'],
    hors_ligne: ['À confirmer', 'alerte', 'Le téléphone n\'a pas pu prévenir le serveur (réseau). Touchez « Réessayer ».'],
    indisponible: ['Non disponibles ici', 'neutre', 'Les notifications ne fonctionnent que dans l\'application installée sur un téléphone.'],
  };

  async function envoyer() {
    setCharge(true);
    const r = await synchroniser();
    setFile(await fileAttente());
    setCharge(false);
    onMessage(r.envoyees ? pluriel(r.envoyees, 'saisie(s) envoyée(s).') : 'Aucune saisie envoyée : toujours pas de réseau ?');
  }

  return (
    <View>
      <Carte style={{ alignItems: 'center', paddingVertical: 24 }}>
        <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: C.bleu, alignItems: 'center', justifyContent: 'center', marginBottom: 12 }}>
          <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 26 }}>{initiales(u.nom)}</T>
        </View>
        <T style={{ fontFamily: P.titre, fontSize: 19, textAlign: 'center' }}>{u.nom}</T>
        <View style={{ marginTop: 6 }}><Badge ton="marque" texte={u.role_libelle} /></View>
      </Carte>

      <Carte style={{ paddingVertical: 4 }}>
        <Ligne icone="mail" libelle="E-mail" valeur={u.email} />
        <Ligne icone="briefcase" libelle="Entreprise" valeur={session.entreprise} dernier />
      </Carte>

      <Carte>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
          <Titre>Notifications du téléphone</Titre>
          {notif && <Badge ton={TEXTE_NOTIF[notif][1] === 'neutre' ? 'neutre' : TEXTE_NOTIF[notif][1]} texte={TEXTE_NOTIF[notif][0]} />}
        </View>
        <Note>{notif ? TEXTE_NOTIF[notif][2] : 'Vérification en cours…'}</Note>
        {notif === 'non_configuree' && !!etatNotifications().detail && <Note>Détail : {etatNotifications().detail}</Note>}
        <View style={{ gap: 8, marginTop: 10 }}>
          {notif === 'refusee' && <Bouton titre="Ouvrir les réglages" icone="settings" onPress={() => Linking.openSettings()} />}
          {notif !== 'active' && notif !== 'indisponible' && <Bouton titre="Réessayer" variante="clair" icone="refresh-cw" charge={chargeNotif === 'activer'} onPress={reessayerNotifications} />}
          {notif === 'active' && <Bouton titre="M'envoyer une notification d'essai" variante="clair" icone="bell" charge={chargeNotif === 'essai'} onPress={essaiNotification} />}
        </View>
      </Carte>

      <Carte>
        <Titre>Mot de passe</Titre>
        {!mdp.ouvert
          ? <>
              <Note>Changez votre mot de passe de connexion. Ce téléphone reste connecté ; vos autres appareils devront se reconnecter.</Note>
              <View style={{ marginTop: 10 }}><Bouton titre="Modifier mon mot de passe" variante="clair" icone="lock" onPress={() => changerMdp({ ouvert: true })} /></View>
            </>
          : <View style={{ gap: 10 }}>
              <Champ libelle="Mot de passe actuel" value={mdp.actuel} onChangeText={(v) => changerMdp({ actuel: v })} secureTextEntry autoComplete="current-password" />
              <Champ libelle="Nouveau mot de passe" value={mdp.nouveau} onChangeText={(v) => changerMdp({ nouveau: v })} secureTextEntry autoComplete="new-password" />
              <Note>10 caractères au moins, avec des lettres et des chiffres.</Note>
              <Champ libelle="Confirmez le nouveau mot de passe" value={mdp.confirme} onChangeText={(v) => changerMdp({ confirme: v })} secureTextEntry autoComplete="new-password" />
              {!!mdp.erreur && <Message texte={mdp.erreur} />}
              <Bouton titre="Enregistrer" icone="check" charge={mdp.charge} onPress={enregistrerMdp} />
              <Bouton titre="Annuler" variante="clair" onPress={() => setMdp({ ouvert: false, actuel: '', nouveau: '', confirme: '', erreur: '', charge: false })} />
            </View>}
      </Carte>

      {empreinte !== 'indisponible' && (
        <Carte>
          <Titre>Connexion par empreinte</Titre>
          <Note>{empreinte === 'active'
            ? 'Activée sur ce téléphone : à la prochaine connexion, votre empreinte suffit.'
            : 'Connectez-vous avec votre empreinte plutôt qu\'avec votre mot de passe, sur ce téléphone seulement.'}</Note>
          <View style={{ marginTop: 10 }}>
            <Bouton titre={empreinte === 'active' ? 'Désactiver' : 'Activer'} variante={empreinte === 'active' ? 'clair' : 'plein'} icone="unlock" onPress={basculerEmpreinte} charge={chargeEmpreinte} />
          </View>
        </Carte>
      )}

      <Carte>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <Titre>Saisies hors ligne</Titre>
          {file.length > 0 && <Badge ton="alerte" texte={String(file.length)} />}
        </View>
        {file.length === 0 && (
          <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}>
            <Icone nom="check-circle" taille={18} couleur={C.ok} /><Note>Tout est synchronisé.</Note>
          </View>
        )}
        {file.map((e, i) => (
          <View key={e.id} style={{ paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
            <T style={{ fontFamily: P.texteMoyen }}>{e.libelle}</T>
            {e.erreur
              ? <><Message texte={`Refusée : ${e.erreur}`} /><Bouton titre="Retirer cette saisie" variante="danger" onPress={async () => { await retirerEnAttente(e.id); setFile(await fileAttente()); }} /></>
              : <Note>En attente de réseau</Note>}
          </View>
        ))}
        {file.some((e) => !e.erreur) && <View style={{ marginTop: 6 }}><Bouton titre="Envoyer maintenant" icone="upload-cloud" onPress={envoyer} charge={charge} /></View>}
      </Carte>

      <Pressable onPress={onDeconnexion} accessibilityRole="button" accessibilityLabel="Se déconnecter"
        style={({ pressed }) => [{ flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center', minHeight: 52, borderRadius: 12, borderWidth: 1, borderColor: C.dangerBord, backgroundColor: '#fff' }, pressed && { opacity: 0.6 }]}>
        <Icone nom="log-out" taille={18} couleur={C.danger} /><T style={{ color: C.danger, fontFamily: P.texteGras }}>Se déconnecter</T>
      </Pressable>
    </View>
  );
}

/** Ligne d'information avec icône (e-mail, entreprise). */
function Ligne({ icone, libelle, valeur, dernier }: { icone: NomIcone; libelle: string; valeur: string; dernier?: boolean }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: dernier ? 0 : 1, borderBottomColor: C.traitFin }}>
      <Icone nom={icone} taille={18} couleur={C.doux} />
      <View style={{ flex: 1 }}><Note>{libelle}</Note><T numberOfLines={1}>{valeur}</T></View>
    </View>
  );
}
