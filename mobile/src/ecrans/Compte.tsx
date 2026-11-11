import React, { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { EnAttente, fileAttente, retirerEnAttente, Session, synchroniser } from '../api';
import { Bouton, Carte, Message, Note, s, Titre } from '../ui';

export default function Compte({ session, onDeconnexion, onMessage, version }: { session: Session; onDeconnexion: () => void; onMessage: (m: string) => void; version: number }) {
  const [file, setFile] = useState<EnAttente[]>([]);
  const [charge, setCharge] = useState(false);
  useEffect(() => { fileAttente().then(setFile); }, [version]);

  async function envoyer() {
    setCharge(true);
    const r = await synchroniser();
    setFile(await fileAttente());
    setCharge(false);
    onMessage(r.envoyees ? `${r.envoyees} saisie(s) envoyée(s).` : 'Aucune saisie envoyée : toujours pas de réseau ?');
  }

  return (
    <View>
      <Carte>
        <Text style={[s.gras, { fontSize: 18 }]}>{session.utilisateur.nom}</Text>
        <Note>{session.utilisateur.role_libelle} · {session.utilisateur.email}</Note>
        <Note>{session.entreprise} — {session.serveur}</Note>
      </Carte>
      <Carte>
        <Titre>Saisies en attente d'envoi</Titre>
        {file.length === 0 && <Note>Aucune. Toutes vos saisies sont sur le serveur.</Note>}
        {file.map((e) => (
          <View key={e.id} style={{ marginBottom: 10 }}>
            <Text>{e.libelle}</Text>
            {e.erreur
              ? <><Message texte={`Refusée par le serveur : ${e.erreur}`} /><Bouton titre="Retirer cette saisie" variante="danger" onPress={async () => { await retirerEnAttente(e.id); setFile(await fileAttente()); }} /></>
              : <Note>En attente de réseau</Note>}
          </View>
        ))}
        {file.some((e) => !e.erreur) && <Bouton titre="Envoyer maintenant" onPress={envoyer} charge={charge} />}
      </Carte>
      <Bouton titre="Se déconnecter" variante="clair" onPress={onDeconnexion} />
    </View>
  );
}
