// Point d'entrée de l'application : polices, session, animation d'ouverture, puis connexion ou application.
// Application : onglets choisis selon les droits sur l'écran racine, écrans de détail dans une pile native
// (React Navigation : animation et bouton retour du système), rafraîchissement et file hors ligne.
import { Montserrat_700Bold } from '@expo-google-fonts/montserrat/700Bold';
import { Montserrat_800ExtraBold } from '@expo-google-fonts/montserrat/800ExtraBold';
import { OpenSans_400Regular } from '@expo-google-fonts/open-sans/400Regular';
import { OpenSans_600SemiBold } from '@expo-google-fonts/open-sans/600SemiBold';
import { OpenSans_700Bold } from '@expo-google-fonts/open-sans/700Bold';
import Feather from '@expo/vector-icons/Feather';
import { createNavigationContainerRef, DefaultTheme, NavigationContainer, StackActions, useIsFocused } from '@react-navigation/native';
import { createNativeStackNavigator, NativeStackScreenProps } from '@react-navigation/native-stack';
import { useFonts } from 'expo-font';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { AppState, BackHandler, Linking, Pressable, View } from 'react-native';
import { KeyboardProvider } from 'react-native-keyboard-controller';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { api, chargerSession, deconnecter, jetonInvitation, deconnecterInactif, definirConfidentialiteRequise, definirExpiration, fileAttente, inactiviteConstatee, inactiviteDepassee, noterActivite, peut, rafraichirProfil, Session, sessionCourante, synchroniser } from './src/api';
import BarreOnglets from './src/BarreOnglets';
import { CadreDefilement, Page } from './src/cadre';
import Accueil from './src/ecrans/Accueil';
import { Achats, FactureFournisseur, FicheCommande, NouvelleCommande } from './src/ecrans/Achats';
import { FicheFacture, FicheOpportunite, ListeFactures, ModifierProspect, Notifications, Pipeline } from './src/ecrans/Bureau';
import { Conversation, ListeMessagerie } from './src/ecrans/Messagerie';
import { FicheReunion, ListeReunions, PlanifierReunion } from './src/ecrans/Reunions';
import { SalleReunion } from './src/reunion/Salle';
import { Programme } from './src/ecrans/Prospection';
import Compte from './src/ecrans/Compte';
import Confidentialite from './src/ecrans/Confidentialite';
import Connexion from './src/ecrans/Connexion';
import DefinirMotDePasse from './src/ecrans/DefinirMotDePasse';
import EspaceClient from './src/ecrans/EspaceClient';
import { FicheCourrier, ListeCourriers, NouveauCourrier } from './src/ecrans/Courrier';
import { ListeDemandes, NouvelleDemande } from './src/ecrans/Depenses';
import { FicheIntervention, ListeInterventions } from './src/ecrans/Interventions';
import { Calendrier, Charge, Gantt, Recherche } from './src/ecrans/Outils';
import { FicheProjet, ListeProjets } from './src/ecrans/Projets';
import { FicheProspect, ListeProspects, NouveauProspect } from './src/ecrans/Prospects';
import { FicheArticle, ListeStock } from './src/ecrans/Stock';
import FicheTache, { MesTaches } from './src/ecrans/Tache';
import Lancement from './src/Lancement';
import { Ecran, Onglet } from './src/nav';
import { activerNotifications, pastilleIcone, retirerNotifications, surNotificationTouchee } from './src/notifications';
import { VerrouDefilement } from './src/PaveSignature';
import { Reference, TableauDeBord } from './src/types';
import { BoutonFlottant, C, Chargement, FeuilleChoix, Icone, Message, NomIcone, P, T, Toast } from './src/ui';

const ICONES: Record<Onglet, NomIcone> = { accueil: 'home', taches: 'check-square', interventions: 'tool', prospects: 'users', courrier: 'mail', depenses: 'credit-card', projets: 'briefcase', stock: 'package', compte: 'user' };
const LIBELLES: Record<Onglet, string> = { accueil: 'Accueil', taches: 'Tâches', interventions: 'Interventions', prospects: 'Prospects', courrier: 'Courrier', depenses: 'Dépenses', projets: 'Projets', stock: 'Stock', compte: 'Compte' };
const TITRES: Record<Onglet, string> = { accueil: 'Tableau de bord', taches: 'Mes tâches', interventions: 'Interventions', prospects: 'Prospects', courrier: 'Courrier', depenses: 'Dépenses', projets: 'Projets', stock: 'Stock', compte: 'Mon compte' };
const TITRES_ECRAN: Record<Ecran['nom'], string> = {
  prospect: 'Fiche prospect', nouveauProspect: 'Nouveau prospect', projet: 'Projet', nouvelleDemande: 'Demande de dépense',
  tache: 'Tâche', gantt: 'Diagramme de Gantt', calendrier: 'Calendrier', recherche: 'Recherche', charge: 'Charge par personne',
  courriers: 'Courrier', courrier: 'Courrier', nouveauCourrier: 'Courrier reçu', stock: 'Stock', article: 'Article',
  notifications: 'Notifications', pipeline: 'Pipeline', prospection: 'Programme de prospection', messagerie: 'Messagerie', conversation: 'Messagerie', opportunite: 'Opportunité', modifierProspect: 'Modifier la fiche', factures: 'Factures', facture: 'Facture',
  demandes: 'Dépenses',
  interventions: 'Interventions', intervention: 'Intervention',
  achats: 'Achats', commande: 'Bon de commande', nouvelleCommande: 'Nouvelle commande', factureFournisseur: 'Facture fournisseur',
  reunions: 'Réunions', reunion: 'Réunion', planifierReunion: 'Planifier une réunion', salleReunion: 'Salle de réunion',
};
const titreEcran = (e: Ecran) => e.nom === 'planifierReunion' ? (e.id ? 'Modifier la réunion' : e.immediate ? 'Réunion immédiate' : 'Planifier une réunion')
  : e.nom === 'nouveauCourrier'
  ? (e.origine ? (e.sens === 'sortant' ? 'Réponse envoyée' : 'Réponse reçue') : e.sens === 'sortant' ? 'Courrier envoyé' : 'Courrier reçu')
  : TITRES_ECRAN[e.nom];

/** Écrans de détail qui sont des listes : ils défilent eux-mêmes (FlatList), sans page autour. */
const ECRANS_LISTE: Ecran['nom'][] = ['courriers', 'factures', 'demandes', 'interventions', 'achats', 'stock', 'messagerie', 'conversation', 'reunions'];
/** Onglets qui sont des listes ; les autres (accueil, compte) sont des pages. */
const ONGLETS_LISTE: Onglet[] = ['taches', 'interventions', 'prospects', 'courrier', 'depenses', 'projets', 'stock'];

// Pile de navigation : l'écran racine (onglets), puis autant d'écrans de détail que nécessaire
type Pile = { racine: undefined; ecran: Ecran };
const Stack = createNativeStackNavigator<Pile>();
const navigation = createNavigationContainerRef<Pile>();
const THEME = { ...DefaultTheme, colors: { ...DefaultTheme.colors, background: C.fond, card: C.bleu, primary: C.or, text: C.texte } };

// L'écran natif reste affiché jusqu'à ce que l'animation d'ouverture prenne le relais, sans clignotement
SplashScreen.preventAutoHideAsync().catch(() => {});

/** Racine : charge la session et les polices ; l'animation d'ouverture reste affichée pendant ce temps. */
export default function App() {
  const [pret, setPret] = useState(false);
  const [intro, setIntro] = useState(true);
  const [session, setSession] = useState<Session | null>(null);
  // Politique de confidentialité à accepter (après la connexion, ou quand le serveur annonce une nouvelle version)
  const [aAccepter, setAAccepter] = useState(false);
  // Lien d'invitation (ou « mot de passe oublié ») reçu par e-mail : l'application s'ouvre sur le choix du mot de passe
  const [jetonLien, setJetonLien] = useState<string | null>(null);
  const [apresLien, setApresLien] = useState<{ email: string; message: string } | null>(null);
  // En cas d'échec du chargement des polices, l'application s'ouvre quand même avec celles du système
  const [policesChargees, erreurPolices] = useFonts({ Montserrat_700Bold, Montserrat_800ExtraBold, OpenSans_400Regular, OpenSans_600SemiBold, OpenSans_700Bold, ...Feather.font });

  useEffect(() => {
    definirExpiration(() => setSession(null));
    definirConfidentialiteRequise(() => setAAccepter(true));
    chargerSession().then((x) => { setSession(x); setPret(true); }).catch(() => setPret(true));
    // Lien qui a lancé l'application, puis ceux touchés pendant qu'elle est ouverte
    Linking.getInitialURL().then((u) => { const j = jetonInvitation(u); if (j) setJetonLien(j); }).catch(() => {});
    const lien = Linking.addEventListener('url', ({ url }) => { const j = jetonInvitation(url); if (j) setJetonLien(j); });
    // Filet de sécurité : l'animation ne reste jamais plus de 8 secondes
    const t = setTimeout(() => setIntro(false), 8000);
    return () => { clearTimeout(t); lien.remove(); };
  }, []);

  // Déconnexion après inactivité : vérifiée toutes les 15 secondes et au retour dans l'application
  useEffect(() => {
    if (!session) return;
    const verifier = () => { if (inactiviteDepassee()) retirerNotifications().then(deconnecterInactif).then(() => { setAAccepter(false); setSession(null); }); };
    const minuteur = setInterval(verifier, 15000);
    const abonnement = AppState.addEventListener('change', (etat) => { if (etat === 'active') verifier(); else noterActivite(); });
    return () => { clearInterval(minuteur); abonnement.remove(); };
  }, [session]);
  const policesPretes = policesChargees || !!erreurPolices;

  return (
    <SafeAreaProvider>
      <KeyboardProvider>
      <StatusBar style="light" />
      {/* Chaque toucher compte comme une activité (repousse la déconnexion automatique) */}
      <View style={{ flex: 1, backgroundColor: C.bleu }} onLayout={() => SplashScreen.hideAsync().catch(() => {})}
        onStartShouldSetResponderCapture={() => { noterActivite(); return false; }}>
        {!pret || !policesPretes ? null
          : jetonLien
            ? <DefinirMotDePasse jeton={jetonLien} onFermer={() => setJetonLien(null)}
                onFini={async (email, message) => {
                  // Le mot de passe de CE compte client est changé : ses sessions sont fermées, on repart de la connexion.
                  // Un collègue connecté qui ouvre le lien d'un client reste connecté.
                  if (session?.client && session.utilisateur.email.toLowerCase() === email.toLowerCase()) {
                    await deconnecter(); setSession(null);
                  }
                  setApresLien({ email, message }); setJetonLien(null);
                }} />
          : session && (aAccepter || session.utilisateur.confidentialite === false)
            ? <Confidentialite onDeconnexion={async () => { await deconnecter(); setAAccepter(false); setSession(null); }}
                onAcceptee={async () => { await rafraichirProfil(); setAAccepter(false); setSession(sessionCourante()); }} />
          : session?.client ? <EspaceClient session={session} onDeconnexion={async () => { await retirerNotifications(); await deconnecter(); setSession(null); }} />
          : session ? <Application session={session} onDeconnexion={async () => { await retirerNotifications(); await deconnecter(); setSession(null); }} />
          : <Connexion key={apresLien?.email ?? ''} onConnecte={(s) => { setApresLien(null); setSession(s); }} emailInitial={apresLien?.email}
              message={apresLien?.message ?? (inactiviteConstatee ? 'Vous avez été déconnecté après une période d’inactivité. Reconnectez-vous pour continuer.' : null)} />}
        {intro && <Lancement pret={pret} polices={policesPretes} onFini={() => setIntro(false)} />}
      </View>
      </KeyboardProvider>
    </SafeAreaProvider>
  );
}

/** État partagé par tous les écrans de l'application connectée. */
type Appli = {
  session: Session; onDeconnexion: () => void;
  onglet: Onglet; setOnglet: (o: Onglet) => void; onglets: Onglet[];
  version: number; enAttente: number; nbNotifs: number; nbMessages: number | null; nbReunions: number | null; message: string | null; effacerMessage: () => void;
  /** Relit les compteurs des pastilles (cloche, messages) après une lecture. */
  compteurs: () => void;
  bord: TableauDeBord | null; reference: Reference | null; erreur: string | null; periode: string; setPeriode: (p: string) => void;
  rafraichir: () => Promise<void>; notifier: (m: string) => void; terminer: (m: string) => void; relanceFaite: (id: number) => void;
  choisirCourrier: () => void;
};
const Contexte = createContext<Appli | null>(null);
const useAppli = () => useContext(Contexte)!;

// Le message de confirmation d'un écran ne suit pas l'utilisateur sur l'écran qu'il ouvre ensuite
let effacerAuDepart = () => {};
/** Ouvre un écran de détail par-dessus l'écran courant. */
const aller = (e: Ecran) => { effacerAuDepart(); if (navigation.isReady()) navigation.dispatch(StackActions.push('ecran', e)); };
const retour = () => { if (navigation.isReady() && navigation.canGoBack()) navigation.goBack(); };
/** Revient à l'écran racine (onglets). */
const versRacine = () => { if (navigation.isReady() && navigation.canGoBack()) navigation.dispatch(StackActions.popToTop()); };

/** Application connectée : onglets selon les droits, pile d'écrans, synchronisation des saisies hors ligne. */
function Application({ session, onDeconnexion }: { session: Session; onDeconnexion: () => void }) {
  const [onglet, setOnglet] = useState<Onglet>('accueil');
  const [version, setVersion] = useState(0); // incrémentée pour recharger les listes
  const [message, setMessage] = useState<string | null>(null);
  const [bord, setBord] = useState<TableauDeBord | null>(null);
  const [reference, setReference] = useState<Reference | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [periode, setPeriode] = useState('mois');
  const [enAttente, setEnAttente] = useState(0);
  const [choixCourrier, setChoixCourrier] = useState(false);
  const [nbNotifs, setNbNotifs] = useState(0);
  const [nbMessages, setNbMessages] = useState<number | null>(null);
  const [nbReunions, setNbReunions] = useState<number | null>(null);

  // Pastilles de la cloche et des messages : relues après chaque lecture, au retour dans l'application,
  // à chaque changement d'écran et toutes les minutes, pour revenir à 0 dès que tout a été lu.
  const compteurs = useCallback(async () => {
    try {
      const c = await api.get('/compteurs');
      setNbNotifs(c.notifications); setNbMessages(c.messages); setNbReunions(typeof c.reunions === 'number' ? c.reunions : null);
      pastilleIcone(c.notifications + c.messages);
    } catch {
      // serveur pas encore à jour ou hors ligne : les pastilles gardent leur dernière valeur
    }
  }, []);
  useEffect(() => {
    const t = setInterval(compteurs, 60000);
    const abonnement = AppState.addEventListener('change', (etat) => { if (etat === 'active') compteurs(); });
    return () => { clearInterval(t); abonnement.remove(); };
  }, [compteurs]);

  const charger = useCallback(async () => {
    try {
      // Les saisies faites sans réseau partent d'abord
      const sync = await synchroniser();
      await rafraichirProfil();
      setEnAttente(sync.restantes);
      if (sync.envoyees) setMessage(`${sync.envoyees} saisie(s) en attente envoyée(s) au serveur.`);
      const [b, r] = await Promise.all([api.get(`/tableau-de-bord?periode=${periode}`), api.get('/reference')]);
      setBord(b); setReference(r); setErreur(null);
      compteurs();
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Chargement impossible.');
      setEnAttente((await fileAttente()).length);
    }
  }, [periode, compteurs]);
  useEffect(() => { charger(); }, [charger]);
  // Notifications push : jeton du téléphone envoyé au serveur ; une notification touchée ouvre l'écran concerné
  useEffect(() => { activerNotifications(); }, []);
  useEffect(() => surNotificationTouchee(aller), []);

  const notifier = useCallback((m: string) => { setMessage(m); fileAttente().then((f) => setEnAttente(f.length)); }, []);
  const effacerMessage = useCallback(() => setMessage(null), []);
  useEffect(() => { effacerAuDepart = effacerMessage; }, [effacerMessage]);

  // Trois onglets au plus entre Accueil et Compte, choisis selon le métier : le courrier pour qui tient le registre,
  // le stock pour qui le fait bouger ; le reste est accessible par les raccourcis de l'accueil.
  const candidats: Onglet[] = [
    ...(!peut('projets') && sessionCourante()?.utilisateur.taches ? ['taches' as Onglet] : []),
    // Interventions de maintenance : en tête pour le technicien, après le métier principal pour les autres
    ...(!peut('maintenance') && sessionCourante()?.utilisateur.interventions ? ['interventions' as Onglet] : []),
    ...(peut('prospects') ? ['prospects' as Onglet] : []), ...(peut('courrier', 'w') ? ['courrier' as Onglet] : []),
    ...(peut('demandes') ? ['depenses' as Onglet] : []), ...(peut('projets') ? ['projets' as Onglet] : []), ...(peut('stock', 'w') ? ['stock' as Onglet] : []),
    // Pour qui gère la maintenance : onglet seulement s'il reste une place (sinon raccourci « Interventions » sur l'accueil)
    ...(peut('maintenance', 'w') ? ['interventions' as Onglet] : []),
  ];
  const onglets: Onglet[] = ['accueil', ...candidats.slice(0, 3), 'compte'];
  const cleOnglets = onglets.join();

  const appli = useMemo<Appli>(() => ({
    session, onDeconnexion, onglet, setOnglet, onglets, version, enAttente, nbNotifs, nbMessages, nbReunions, compteurs, message, effacerMessage, bord, reference, erreur, periode, setPeriode, notifier,
    rafraichir: async () => { await charger(); setVersion((v) => v + 1); },
    terminer: (m: string) => { retour(); notifier(m); setVersion((v) => v + 1); charger(); },
    relanceFaite: async (id: number) => {
      try { await api.post(`/relances/${id}/fait`); notifier('Relance marquée comme faite.'); }
      catch (e) { setErreur(e instanceof Error ? e.message : 'Action impossible.'); }
      charger();
    },
    choisirCourrier: () => setChoixCourrier(true),
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }), [session, onDeconnexion, onglet, cleOnglets, version, enAttente, nbNotifs, nbMessages, nbReunions, compteurs, message, effacerMessage, bord, reference, erreur, periode, notifier, charger]);

  return (
    <Contexte.Provider value={appli}>
      <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top', 'left', 'right']}>
        <NavigationContainer ref={navigation} theme={THEME} onStateChange={compteurs}>
          <Stack.Navigator screenOptions={{ headerShown: false, contentStyle: { backgroundColor: C.fond }, animation: 'slide_from_right' }}>
            <Stack.Screen name="racine" component={Racine} />
            <Stack.Screen name="ecran" component={EcranDetail} />
          </Stack.Navigator>
        </NavigationContainer>
        <FeuilleChoix visible={choixCourrier} titre="Enregistrer un courrier" valeur={null as string | null} onFermer={() => setChoixCourrier(false)}
          options={[{ valeur: 'entrant', texte: 'Courrier reçu', detail: 'Le photographier et le confier à un service' }, { valeur: 'sortant', texte: 'Courrier envoyé', detail: 'Une lettre, une offre, une réponse partie de chez nous' }]}
          onChoisir={(v) => { setChoixCourrier(false); if (v) aller({ nom: 'nouveauCourrier', sens: v as 'entrant' | 'sortant' }); }} />
      </SafeAreaView>
    </Contexte.Provider>
  );
}

/** Bandeau bleu en haut de chaque écran : retour, titre, saisies en attente, notifications et recherche. */
function EnTete({ titre, detail }: { titre: string; detail: boolean }) {
  const a = useAppli();
  return (
    <View style={{ paddingHorizontal: 8, minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: C.bleu }}>
      {detail ? (
        <Pressable onPress={retour} accessibilityRole="button" accessibilityLabel="Retour" hitSlop={6} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
          <Icone nom="chevron-left" taille={26} couleur="#fff" />
        </Pressable>
      ) : <View style={{ width: 12 }} />}
      <T accessibilityRole="header" style={{ color: '#fff', fontSize: 18, fontFamily: P.titre, flex: 1 }} numberOfLines={1}>{titre}</T>
      {a.enAttente > 0 && (
        <Pressable onPress={() => { versRacine(); a.setOnglet('compte'); }} accessibilityRole="button" accessibilityLabel={`${a.enAttente} saisie(s) en attente d'envoi`}
          style={{ flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 36, paddingHorizontal: 10, borderRadius: 18, backgroundColor: 'rgba(242,135,5,.18)', marginRight: 4 }}>
          <Icone nom="wifi-off" taille={14} couleur={C.orSurBleu} />
          <T style={{ color: C.orSurBleu, fontSize: 13, fontFamily: P.texteGras }}>{a.enAttente} en attente</T>
        </Pressable>
      )}
      {!detail && (
        <Pressable onPress={() => aller({ nom: 'notifications' })} accessibilityRole="button" accessibilityLabel={a.nbNotifs ? `Notifications, ${a.nbNotifs} nouvelle(s)` : 'Notifications'} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
          <Icone nom="bell" taille={22} couleur="#fff" />
          {a.nbNotifs > 0 && (
            <View style={{ position: 'absolute', top: 6, right: 5, minWidth: 18, height: 18, paddingHorizontal: 4, borderRadius: 9, backgroundColor: C.danger, borderWidth: 2, borderColor: C.bleu, alignItems: 'center', justifyContent: 'center' }}>
              <T style={{ color: '#fff', fontSize: 10, fontFamily: P.texteGras }}>{a.nbNotifs > 9 ? '9+' : a.nbNotifs}</T>
            </View>
          )}
        </Pressable>
      )}
      {!detail && (
        <Pressable onPress={() => aller({ nom: 'recherche' })} accessibilityRole="button" accessibilityLabel="Rechercher" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
          <Icone nom="search" taille={22} couleur="#fff" />
        </Pressable>
      )}
    </View>
  );
}

/**
 * Corps d'un écran : une liste défile seule, le reste dans une page ; le défilement est coupé pendant une signature.
 * Le message de confirmation ne s'affiche que sur l'écran visible.
 */
function Corps({ liste, rafraichir, bas, children, flottant }: { liste: boolean; rafraichir?: () => Promise<void>; bas?: number; children: React.ReactNode; flottant?: React.ReactNode }) {
  const a = useAppli();
  const visible = useIsFocused();
  const [defilable, setDefilable] = useState(true);
  const cadre = useMemo(() => ({ rafraichir, bas, defilable }), [rafraichir, bas, defilable]);
  return (
    <View style={{ flex: 1, backgroundColor: C.fond }}>
      <VerrouDefilement.Provider value={setDefilable}>
        <CadreDefilement.Provider value={cadre}>
          {liste ? children : <Page>{children}</Page>}
        </CadreDefilement.Provider>
      </VerrouDefilement.Provider>
      {flottant}
      {visible && <Toast texte={a.message} onFin={a.effacerMessage} />}
    </View>
  );
}

/** Écran racine : contenu de l'onglet choisi et barre d'onglets. */
function Racine() {
  const a = useAppli();
  const { onglet, onglets, version } = a;

  // Bouton retour d'Android sur la racine : revient d'abord à l'accueil au lieu de quitter
  const visible = useIsFocused();
  useEffect(() => {
    if (!visible) return;
    const abonnement = BackHandler.addEventListener('hardwareBackPress', () => {
      if (onglet !== 'accueil') { a.setOnglet('accueil'); return true; }
      return false;
    });
    return () => abonnement.remove();
  }, [visible, onglet, a]);

  let contenu: React.ReactNode;
  if (onglet === 'accueil') {
    contenu = (
      <>
        <Message texte={a.erreur} />
        {a.bord ? <Accueil d={{ ...a.bord, ...(a.nbMessages === null ? {} : { messages_non_lus: a.nbMessages }), ...(a.nbReunions === null ? {} : { reunions_ouvertes: a.nbReunions }) }} aller={aller} onglets={onglets} onRelanceFaite={a.relanceFaite} charge={peut('charge')} periode={a.periode} choisirPeriode={a.setPeriode} />
          : a.erreur ? null : <Chargement />}
      </>
    );
  } else if (onglet === 'prospects') contenu = <ListeProspects aller={aller} version={version} />;
  else if (onglet === 'courrier') contenu = <ListeCourriers aller={aller} version={version} />;
  else if (onglet === 'stock') contenu = <ListeStock aller={aller} version={version} />;
  else if (onglet === 'depenses') contenu = <ListeDemandes aller={aller} version={version} onMessage={a.notifier} />;
  else if (onglet === 'projets') contenu = <ListeProjets aller={aller} version={version} />;
  else if (onglet === 'taches') contenu = <MesTaches aller={aller} version={version} />;
  else if (onglet === 'interventions') contenu = <ListeInterventions aller={aller} version={version} />;
  else contenu = <Compte session={a.session} onDeconnexion={a.onDeconnexion} onMessage={a.notifier} version={version + a.enAttente} />;

  const flottant = onglet === 'prospects' && peut('prospects', 'w') ? <BoutonFlottant libelle="Nouveau prospect" icone="user-plus" onPress={() => aller({ nom: 'nouveauProspect' })} />
    : onglet === 'courrier' && peut('courrier', 'w') ? <BoutonFlottant libelle="Enregistrer un courrier" icone="mail" onPress={a.choisirCourrier} />
    : onglet === 'depenses' ? <BoutonFlottant libelle="Nouvelle demande de dépense" onPress={() => aller({ nom: 'nouvelleDemande' })} />
    : null;

  return (
    <View style={{ flex: 1, backgroundColor: C.fond }}>
      <EnTete titre={TITRES[onglet]} detail={false} />
      {/* Chaque onglet garde sa propre position de défilement : la clé recrée la liste au changement d'onglet */}
      <Corps key={onglet} liste={ONGLETS_LISTE.includes(onglet)} rafraichir={a.rafraichir} bas={flottant ? 110 : undefined} flottant={flottant}>{contenu}</Corps>
      <BarreOnglets onglets={onglets} actif={onglet} icones={ICONES} libelles={LIBELLES} onChoisir={(o) => { a.effacerMessage(); a.setOnglet(o); }} />
    </View>
  );
}

/** Écran de détail ouvert par-dessus les onglets (fiche, formulaire, liste secondaire). */
function EcranDetail({ route }: NativeStackScreenProps<Pile, 'ecran'>) {
  const a = useAppli();
  const ecran = route.params;
  const { version, reference, notifier, terminer } = a;
  // La salle de réunion occupe tout l'écran (thème sombre, ses propres commandes)
  if (ecran.nom === 'salleReunion') return <SalleReunion key={ecran.id} id={ecran.id} fermer={() => { retour(); a.compteurs(); }} />;

  let contenu: React.ReactNode;
  switch (ecran.nom) {
    case 'prospect': contenu = <FicheProspect key={`p${ecran.id}-${version}`} id={ecran.id} types={reference?.types_interaction ?? []} onMessage={notifier} aller={aller} />; break;
    case 'notifications': contenu = <Notifications aller={aller} onVues={a.compteurs} ouvrirDemandes={() => {
      versRacine();
      if (a.onglets.includes('depenses')) a.setOnglet('depenses'); else { a.setOnglet('accueil'); aller({ nom: 'demandes' }); }
    }} />; break;
    case 'pipeline': contenu = <Pipeline aller={aller} version={version} />; break;
    case 'prospection': contenu = <Programme aller={aller} version={version} onMessage={notifier} />; break;
    case 'messagerie': contenu = <ListeMessagerie aller={aller} version={version} />; break;
    case 'conversation': contenu = <Conversation key={ecran.id} id={ecran.id} aller={aller} onMessage={notifier} onLu={a.compteurs} />; break;
    case 'opportunite': contenu = <FicheOpportunite key={ecran.id} id={ecran.id} aller={aller} onMessage={notifier} />; break;
    case 'modifierProspect': contenu = <ModifierProspect id={ecran.id} origines={reference?.origines ?? []} onTermine={terminer} />; break;
    case 'factures': contenu = <ListeFactures aller={aller} version={version} />; break;
    case 'facture': contenu = <FicheFacture key={ecran.id} id={ecran.id} onMessage={notifier} />; break;
    case 'demandes': contenu = <ListeDemandes aller={aller} version={version} onMessage={notifier} />; break;
    case 'nouveauProspect': contenu = <NouveauProspect origines={reference?.origines ?? ['Terrain']} onTermine={terminer} />; break;
    case 'projet': contenu = <FicheProjet key={`pr${ecran.id}-${version}`} id={ecran.id} aller={aller} onMessage={notifier} />; break;
    case 'tache': contenu = <FicheTache key={ecran.id} id={ecran.id} statuts={reference?.statuts_tache ?? []} aller={aller} onMessage={notifier} />; break;
    case 'gantt': contenu = <Gantt id={ecran.id} aller={aller} />; break;
    case 'interventions': contenu = <ListeInterventions aller={aller} version={version} />; break;
    case 'intervention': contenu = <FicheIntervention key={`i${ecran.id}-${version}`} id={ecran.id} onMessage={notifier} />; break;
    case 'achats': contenu = <Achats aller={aller} version={version} />; break;
    case 'commande': contenu = <FicheCommande key={`bc${ecran.id}-${version}`} id={ecran.id} aller={aller} onMessage={notifier} />; break;
    case 'nouvelleCommande': contenu = <NouvelleCommande fournisseur={ecran.fournisseur} onTermine={terminer} />; break;
    case 'factureFournisseur': contenu = <FactureFournisseur commande={ecran.commande} onTermine={terminer} />; break;
    case 'reunions': contenu = <ListeReunions aller={aller} version={version} />; break;
    case 'reunion': contenu = <FicheReunion key={`re${ecran.id}-${version}`} id={ecran.id} aller={aller} onMessage={notifier} />; break;
    case 'planifierReunion': contenu = <PlanifierReunion id={ecran.id} immediate={ecran.immediate} aller={aller} onTermine={terminer} />; break;
    case 'calendrier': contenu = <Calendrier aller={aller} />; break;
    case 'recherche': contenu = <Recherche aller={aller} />; break;
    case 'charge': contenu = <Charge aller={aller} />; break;
    case 'courriers': contenu = <ListeCourriers aller={aller} version={version} />; break;
    case 'courrier': contenu = <FicheCourrier key={ecran.id} id={ecran.id} reference={reference} onMessage={notifier} aller={aller} />; break;
    case 'nouveauCourrier': contenu = reference ? <NouveauCourrier key={`${ecran.sens}-${ecran.origine?.id ?? 0}-${ecran.tiers?.id ?? 0}`} reference={reference} sens={ecran.sens} origine={ecran.origine} tiers={ecran.tiers} onTermine={terminer} /> : <Chargement />; break;
    case 'stock': contenu = <ListeStock aller={aller} version={version} />; break;
    case 'article': contenu = <FicheArticle key={ecran.id} id={ecran.id} onMessage={notifier} />; break;
    case 'nouvelleDemande': contenu = reference ? <NouvelleDemande reference={reference} onTermine={terminer} /> : <Chargement />; break;
  }

  const flottant = ecran.nom === 'courriers' && peut('courrier', 'w') ? <BoutonFlottant libelle="Enregistrer un courrier" icone="mail" onPress={a.choisirCourrier} /> : null;
  return (
    <View style={{ flex: 1, backgroundColor: C.fond }}>
      <EnTete titre={titreEcran(ecran)} detail />
      <Corps liste={ECRANS_LISTE.includes(ecran.nom)} bas={flottant ? 110 : undefined} flottant={flottant}>{contenu}</Corps>
    </View>
  );
}
