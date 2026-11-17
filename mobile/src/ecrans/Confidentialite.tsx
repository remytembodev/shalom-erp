// Politique de confidentialité à accepter : affichée après la connexion, et à chaque nouvelle version du texte
import React, { useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api } from '../api';
import { useDonnees } from '../hooks';
import { Bouton, C, Chargement, Icone, Message, Note, P, T } from '../ui';

type Texte = { version: string; date: string; engagement: string; sections: { titre: string; paragraphes: string[] }[] };

/** Écran plein : texte servi par le serveur (le même que sur le web), case à cocher, accepter ou se déconnecter. */
export default function Confidentialite({ onAcceptee, onDeconnexion }: { onAcceptee: () => void; onDeconnexion: () => void }) {
  const { donnees: texte, erreur, charge, recharger } = useDonnees<Texte>(() => api.get('/confidentialite'), []);
  const [lu, setLu] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  const [erreurEnvoi, setErreurEnvoi] = useState<string | null>(null);

  async function accepter() {
    if (!texte) return;
    setEnvoi(true); setErreurEnvoi(null);
    try { await api.post('/confidentialite/accepter', { version: texte.version }); onAcceptee(); }
    catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Acceptation impossible.'); await recharger(); }
    finally { setEnvoi(false); }
  }

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top', 'left', 'right', 'bottom']}>
      <View style={{ paddingHorizontal: 20, paddingVertical: 18, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        <Icone nom="shield" taille={22} couleur={C.or} />
        <T accessibilityRole="header" style={{ color: '#fff', fontFamily: P.titre, fontSize: 18, flex: 1 }}>Politique de confidentialité et d'utilisation</T>
      </View>
      <View style={{ flex: 1, backgroundColor: C.fond, borderTopLeftRadius: 24, borderTopRightRadius: 24, overflow: 'hidden' }}>
        <ScrollView contentContainerStyle={{ padding: 20, paddingBottom: 12 }}>
          <T style={{ color: C.texte2, marginBottom: 14 }}>Veuillez prendre connaissance de la présente politique et l'accepter avant d'accéder à l'Application.</T>
          <Message texte={erreur} />
          {charge && !texte && <Chargement lignes={6} />}
          {texte?.sections.map((s) => (
            <View key={s.titre} style={{ marginBottom: 14 }}>
              <T accessibilityRole="header" style={{ fontFamily: P.titre, fontSize: 15, marginBottom: 6 }}>{s.titre}</T>
              {s.paragraphes.map((p, i) => <T key={i} style={{ color: C.texte2, fontSize: 14, lineHeight: 21, marginBottom: 6 }}>{p}</T>)}
            </View>
          ))}
          {texte && <Note>Version du {texte.date}.</Note>}
        </ScrollView>
        <View style={{ padding: 16, borderTopWidth: 1, borderTopColor: C.trait, backgroundColor: '#fff', gap: 10 }}>
          <Pressable onPress={() => setLu(!lu)} accessibilityRole="checkbox" accessibilityState={{ checked: lu }} disabled={!texte}
            style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44 }}>
            <View style={{ width: 24, height: 24, borderRadius: 6, borderWidth: 2, borderColor: lu ? C.bleu : C.champ, backgroundColor: lu ? C.bleu : '#fff', alignItems: 'center', justifyContent: 'center' }}>
              {lu && <Icone nom="check" taille={16} couleur="#fff" />}
            </View>
            <T style={{ flex: 1, fontFamily: P.texteMoyen, fontSize: 14 }}>{texte?.engagement ?? "J'ai lu la politique et je l'accepte."}</T>
          </Pressable>
          <Message texte={erreurEnvoi} />
          <Bouton titre="Accepter et continuer" onPress={accepter} charge={envoi} desactive={!lu || !texte} />
          <Bouton titre="Refuser et se déconnecter" variante="tertiaire" onPress={onDeconnexion} />
        </View>
      </View>
    </SafeAreaView>
  );
}
