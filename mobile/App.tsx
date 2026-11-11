import { StatusBar } from 'expo-status-bar';
import React, { useCallback, useEffect, useState } from 'react';
import { BackHandler, KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { api, chargerSession, deconnecter, definirExpiration, fileAttente, peut, Session, synchroniser } from './src/api';
import Accueil from './src/ecrans/Accueil';
import Compte from './src/ecrans/Compte';
import Connexion from './src/ecrans/Connexion';
import { ListeDemandes, NouvelleDemande } from './src/ecrans/Depenses';
import { Calendrier, Charge, Gantt, Recherche } from './src/ecrans/Outils';
import { FicheProjet, ListeProjets } from './src/ecrans/Projets';
import { FicheProspect, ListeProspects, NouveauProspect } from './src/ecrans/Prospects';
import FicheTache from './src/ecrans/Tache';
import { Ecran, Onglet } from './src/nav';
import { C, Chargement, Message, s } from './src/ui';

const TITRES: Record<Onglet, string> = { accueil: 'Tableau de bord', prospects: 'Prospects', depenses: 'Dépenses', projets: 'Projets', compte: 'Mon compte' };
const TITRES_ECRAN: Record<Ecran['nom'], string> = {
  prospect: 'Fiche prospect', nouveauProspect: 'Nouveau prospect', projet: 'Projet', nouvelleDemande: 'Demande de dépense',
  tache: 'Tâche', gantt: 'Diagramme de Gantt', calendrier: 'Calendrier', recherche: 'Recherche', charge: 'Charge par personne',
};

export default function App() {
  const [pret, setPret] = useState(false);
  const [session, setSession] = useState<Session | null>(null);

  useEffect(() => {
    definirExpiration(() => setSession(null));
    chargerSession().then((x) => { setSession(x); setPret(true); });
  }, []);

  return (
    <SafeAreaProvider>
      <StatusBar style="light" />
      {!pret ? <View style={{ flex: 1, backgroundColor: C.marqueFonce }} />
        : session ? <Application session={session} onDeconnexion={async () => { await deconnecter(); setSession(null); }} />
        : <Connexion onConnecte={setSession} />}
    </SafeAreaProvider>
  );
}

function Application({ session, onDeconnexion }: { session: Session; onDeconnexion: () => void }) {
  const [onglet, setOnglet] = useState<Onglet>('accueil');
  const [pile, setPile] = useState<Ecran[]>([]);
  const [version, setVersion] = useState(0); // incrémentée pour recharger les listes
  const [message, setMessage] = useState<string | null>(null);
  const [bord, setBord] = useState<any>(null);
  const [reference, setReference] = useState<any>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [rafraichit, setRafraichit] = useState(false);
  const [enAttente, setEnAttente] = useState(0);

  const charger = useCallback(async () => {
    try {
      // Les saisies faites sans réseau partent d'abord
      const sync = await synchroniser();
      setEnAttente(sync.restantes);
      if (sync.envoyees) setMessage(`${sync.envoyees} saisie(s) en attente envoyée(s) au serveur.`);
      const [b, r] = await Promise.all([api.get('/tableau-de-bord'), api.get('/reference')]);
      setBord(b); setReference(r); setErreur(null);
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Chargement impossible.');
      setEnAttente((await fileAttente()).length);
    }
  }, []);
  useEffect(() => { charger(); }, [charger]);

  const rafraichir = async () => { setRafraichit(true); await charger(); setVersion((v) => v + 1); setRafraichit(false); };
  const aller = (e: Ecran) => { setMessage(null); setPile((p) => [...p, e]); };
  const retour = useCallback(() => { setPile((p) => p.slice(0, -1)); }, []);
  const notifier = (m: string) => { setMessage(m); fileAttente().then((f) => setEnAttente(f.length)); };
  const terminer = (m: string) => { retour(); notifier(m); setVersion((v) => v + 1); charger(); };

  // Bouton retour d'Android : revient à l'écran précédent au lieu de quitter
  useEffect(() => {
    const abonnement = BackHandler.addEventListener('hardwareBackPress', () => {
      if (pile.length) { retour(); return true; }
      if (onglet !== 'accueil') { setOnglet('accueil'); return true; }
      return false;
    });
    return () => abonnement.remove();
  }, [pile.length, onglet, retour]);

  const onglets: Onglet[] = ['accueil', ...(peut('prospects') ? ['prospects' as Onglet] : []), ...(peut('demandes') ? ['depenses' as Onglet] : []),
    ...(peut('projets') ? ['projets' as Onglet] : []), 'compte'];
  const ecran = pile[pile.length - 1];

  let contenu: React.ReactNode;
  if (ecran?.nom === 'prospect') contenu = <FicheProspect id={ecran.id} types={reference?.types_interaction ?? []} onMessage={notifier} />;
  else if (ecran?.nom === 'nouveauProspect') contenu = <NouveauProspect origines={reference?.origines ?? ['Terrain']} onTermine={terminer} />;
  else if (ecran?.nom === 'projet') contenu = <FicheProjet id={ecran.id} aller={aller} />;
  else if (ecran?.nom === 'tache') contenu = <FicheTache key={ecran.id} id={ecran.id} statuts={reference?.statuts_tache ?? []} aller={aller} onMessage={notifier} />;
  else if (ecran?.nom === 'gantt') contenu = <Gantt id={ecran.id} aller={aller} />;
  else if (ecran?.nom === 'calendrier') contenu = <Calendrier aller={aller} />;
  else if (ecran?.nom === 'recherche') contenu = <Recherche aller={aller} />;
  else if (ecran?.nom === 'charge') contenu = <Charge aller={aller} />;
  else if (ecran?.nom === 'nouvelleDemande') contenu = reference ? <NouvelleDemande reference={reference} onTermine={terminer} /> : <Chargement />;
  else if (onglet === 'accueil') contenu = bord ? <Accueil d={bord} aller={aller} charge={peut('projets') && session.utilisateur.role !== 'commercial'} /> : erreur ? null : <Chargement />;
  else if (onglet === 'prospects') contenu = <ListeProspects aller={aller} version={version} />;
  else if (onglet === 'depenses') contenu = <ListeDemandes aller={aller} version={version} onMessage={notifier} />;
  else if (onglet === 'projets') contenu = <ListeProjets aller={aller} version={version} />;
  else contenu = <Compte session={session} onDeconnexion={onDeconnexion} onMessage={notifier} version={version + enAttente} />;

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.marqueFonce }} edges={['top', 'left', 'right']}>
      <View style={{ paddingHorizontal: 14, paddingVertical: 12, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        {ecran && <Pressable onPress={retour} accessibilityRole="button" accessibilityLabel="Retour" hitSlop={10}><Text style={{ color: '#fff', fontSize: 16 }}>‹ Retour</Text></Pressable>}
        <Text style={{ color: '#fff', fontSize: 18, fontWeight: '700', flex: 1 }} numberOfLines={1}>{ecran ? TITRES_ECRAN[ecran.nom] : TITRES[onglet]}</Text>
        {enAttente > 0 && <Pressable onPress={() => { setPile([]); setOnglet('compte'); }} accessibilityRole="button"><Text style={{ color: '#ffd98a', fontSize: 13 }}>{enAttente} en attente</Text></Pressable>}
      </View>
      <KeyboardAvoidingView style={{ flex: 1, backgroundColor: C.fond }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={s.page} keyboardShouldPersistTaps="handled"
          refreshControl={ecran ? undefined : <RefreshControl refreshing={rafraichit} onRefresh={rafraichir} tintColor={C.marque} />}>
          <Message texte={message} ton="ok" />
          {!ecran && onglet === 'accueil' && <Message texte={erreur} />}
          {contenu}
        </ScrollView>
      </KeyboardAvoidingView>
      {!ecran && (
        <SafeAreaView edges={['bottom']} style={{ backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: C.trait }}>
          <View style={{ flexDirection: 'row' }}>
            {onglets.map((o) => (
              <Pressable key={o} onPress={() => { setMessage(null); setOnglet(o); }} accessibilityRole="tab" accessibilityState={{ selected: onglet === o }}
                style={{ flex: 1, paddingVertical: 12, alignItems: 'center', borderTopWidth: 3, borderTopColor: onglet === o ? C.marque : 'transparent' }}>
                <Text style={{ fontSize: 12, fontWeight: onglet === o ? '700' : '500', color: onglet === o ? C.marque : C.doux }} numberOfLines={1}>
                  {o === 'accueil' ? 'Accueil' : o === 'compte' ? 'Compte' : TITRES[o]}
                </Text>
              </Pressable>
            ))}
          </View>
        </SafeAreaView>
      )}
    </SafeAreaView>
  );
}
