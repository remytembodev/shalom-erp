// Mon compte : identité, connexion par empreinte, saisies hors ligne en attente, déconnexion.
import React, { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { EnAttente, fileAttente, retirerEnAttente, Session, synchroniser, pluriel } from '../api';
import { activerEmpreinte, compteEmpreinte, desactiverEmpreinte, empreinteDisponible } from '../empreinte';
import { Badge, Bouton, C, Carte, Icone, Message, NomIcone, Note, P, T, Titre } from '../ui';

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
  async function basculerEmpreinte() {
    setChargeEmpreinte(true);
    try {
      if (empreinte === 'active') { await desactiverEmpreinte(); onMessage('Connexion par empreinte désactivée sur ce téléphone.'); }
      else { await desactiverEmpreinte(); await activerEmpreinte(session); onMessage('Connexion par empreinte activée.'); }
    } catch (e) { onMessage(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setChargeEmpreinte(false); lireEmpreinte(); }
  }
  const u = session.utilisateur;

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
