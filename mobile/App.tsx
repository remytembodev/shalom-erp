// Point d'entrée de l'application : polices, session, animation d'ouverture, puis connexion ou application.
// Application : onglets choisis selon les droits, pile d'écrans de détail, rafraîchissement et file hors ligne.
import { Montserrat_700Bold } from '@expo-google-fonts/montserrat/700Bold';
import { Montserrat_800ExtraBold } from '@expo-google-fonts/montserrat/800ExtraBold';
import { OpenSans_400Regular } from '@expo-google-fonts/open-sans/400Regular';
import { OpenSans_600SemiBold } from '@expo-google-fonts/open-sans/600SemiBold';
import { OpenSans_700Bold } from '@expo-google-fonts/open-sans/700Bold';
import Feather from '@expo/vector-icons/Feather';
import { useFonts } from 'expo-font';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import React, { useCallback, useEffect, useState } from 'react';
import { AppState } from 'react-native';
import { activerNotifications, retirerNotifications, surNotificationTouchee } from './src/notifications';
import { BackHandler, KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { api, chargerSession, deconnecter, deconnecterInactif, definirConfidentialiteRequise, definirExpiration, fileAttente, inactiviteConstatee, inactiviteDepassee, noterActivite, peut, rafraichirProfil, Session, sessionCourante, synchroniser } from './src/api';
import Accueil from './src/ecrans/Accueil';
import { Achats, FactureFournisseur, FicheCommande, NouvelleCommande } from './src/ecrans/Achats';
import Compte from './src/ecrans/Compte';
import Confidentialite from './src/ecrans/Confidentialite';
import Connexion from './src/ecrans/Connexion';
import { ListeDemandes, NouvelleDemande } from './src/ecrans/Depenses';
import { Calendrier, Charge, Gantt, Recherche } from './src/ecrans/Outils';
import { FicheIntervention, ListeInterventions } from './src/ecrans/Interventions';
import { FicheProjet, ListeProjets } from './src/ecrans/Projets';
import { FicheProspect, ListeProspects, NouveauProspect } from './src/ecrans/Prospects';
import FicheTache, { MesTaches } from './src/ecrans/Tache';
import { FicheCourrier, ListeCourriers, NouveauCourrier } from './src/ecrans/Courrier';
import { FicheArticle, ListeStock } from './src/ecrans/Stock';
import { FicheFacture, FicheOpportunite, ListeFactures, ModifierProspect, Notifications, Pipeline } from './src/ecrans/Bureau';
import BarreOnglets from './src/BarreOnglets';
import Lancement from './src/Lancement';
import { Ecran, Onglet } from './src/nav';
import { VerrouDefilement } from './src/PaveSignature';
import { BoutonFlottant, C, Chargement, FeuilleChoix, Icone, Message, NomIcone, P, T, Toast, s } from './src/ui';

const ICONES: Record<Onglet, NomIcone> = { accueil: 'home', taches: 'check-square', interventions: 'tool', prospects: 'users', courrier: 'mail', depenses: 'credit-card', projets: 'briefcase', stock: 'package', compte: 'user' };
const LIBELLES: Record<Onglet, string> = { accueil: 'Accueil', taches: 'Tâches', interventions: 'Interventions', prospects: 'Prospects', courrier: 'Courrier', depenses: 'Dépenses', projets: 'Projets', stock: 'Stock', compte: 'Compte' };
const TITRES: Record<Onglet, string> = { accueil: 'Tableau de bord', taches: 'Mes tâches', interventions: 'Interventions', prospects: 'Prospects', courrier: 'Courrier', depenses: 'Dépenses', projets: 'Projets', stock: 'Stock', compte: 'Mon compte' };
const TITRES_ECRAN: Record<Ecran['nom'], string> = {
  prospect: 'Fiche prospect', nouveauProspect: 'Nouveau prospect', projet: 'Projet', nouvelleDemande: 'Demande de dépense',
  tache: 'Tâche', gantt: 'Diagramme de Gantt', calendrier: 'Calendrier', recherche: 'Recherche', charge: 'Charge par personne',
  courriers: 'Courrier', courrier: 'Courrier', nouveauCourrier: 'Courrier reçu', stock: 'Stock', article: 'Article',
  notifications: 'Notifications', pipeline: 'Pipeline', opportunite: 'Opportunité', modifierProspect: 'Modifier la fiche', factures: 'Factures', facture: 'Facture',
  demandes: 'Dépenses',
  interventions: 'Interventions', intervention: 'Intervention',
  achats: 'Achats', commande: 'Bon de commande', nouvelleCommande: 'Nouvelle commande', factureFournisseur: 'Facture fournisseur',
};

// L'écran natif reste affiché jusqu'à ce que l'animation d'ouverture prenne le relais, sans clignotement
SplashScreen.preventAutoHideAsync().catch(() => {});

/** Racine : charge la session et les polices ; l'animation d'ouverture reste affichée pendant ce temps. */
export default function App() {
  const [pret, setPret] = useState(false);
  const [intro, setIntro] = useState(true);
  const [session, setSession] = useState<Session | null>(null);
  // Politique de confidentialité à accepter (après la connexion, ou quand le serveur annonce une nouvelle version)
  const [aAccepter, setAAccepter] = useState(false);
  // En cas d'échec du chargement des polices, l'application s'ouvre quand même avec celles du système
  const [policesChargees, erreurPolices] = useFonts({ Montserrat_700Bold, Montserrat_800ExtraBold, OpenSans_400Regular, OpenSans_600SemiBold, OpenSans_700Bold, ...Feather.font });

  useEffect(() => {
    definirExpiration(() => setSession(null));
    definirConfidentialiteRequise(() => setAAccepter(true));
    chargerSession().then((x) => { setSession(x); setPret(true); }).catch(() => setPret(true));
    // Filet de sécurité : l'animation ne reste jamais plus de 8 secondes
    const t = setTimeout(() => setIntro(false), 8000);
    return () => clearTimeout(t);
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
      <StatusBar style="light" />
      {/* Chaque toucher compte comme une activité (repousse la déconnexion automatique) */}
      <View style={{ flex: 1, backgroundColor: C.bleu }} onLayout={() => SplashScreen.hideAsync().catch(() => {})}
        onStartShouldSetResponderCapture={() => { noterActivite(); return false; }}>
        {!pret || !policesPretes ? null
          : session && (aAccepter || session.utilisateur.confidentialite === false)
            ? <Confidentialite onDeconnexion={async () => { await deconnecter(); setAAccepter(false); setSession(null); }}
                onAcceptee={async () => { await rafraichirProfil(); setAAccepter(false); setSession(sessionCourante()); }} />
          : session ? <Application session={session} onDeconnexion={async () => { await retirerNotifications(); await deconnecter(); setSession(null); }} />
          : <Connexion onConnecte={setSession} message={inactiviteConstatee ? 'Vous avez été déconnecté après une période d’inactivité. Reconnectez-vous pour continuer.' : null} />}
        {intro && <Lancement pret={pret} polices={policesPretes} onFini={() => setIntro(false)} />}
      </View>
    </SafeAreaProvider>
  );
}

/** Application connectée : onglets selon les droits, pile d'écrans, synchronisation des saisies hors ligne. */
function Application({ session, onDeconnexion }: { session: Session; onDeconnexion: () => void }) {
  const [onglet, setOnglet] = useState<Onglet>('accueil');
  const [pile, setPile] = useState<Ecran[]>([]);
  const [version, setVersion] = useState(0); // incrémentée pour recharger les listes
  const [message, setMessage] = useState<string | null>(null);
  const [bord, setBord] = useState<any>(null);
  const [reference, setReference] = useState<any>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [rafraichit, setRafraichit] = useState(false);
  // Coupé pendant que le client signe : la page ne doit pas défiler sous son doigt
  const [defilable, setDefilable] = useState(true);
  const [periode, setPeriode] = useState('mois');
  const [enAttente, setEnAttente] = useState(0);
  const [choixCourrier, setChoixCourrier] = useState(false);
  const [nbNotifs, setNbNotifs] = useState(0);

  const charger = useCallback(async () => {
    try {
      // Les saisies faites sans réseau partent d'abord
      const sync = await synchroniser();
      await rafraichirProfil();
      setEnAttente(sync.restantes);
      if (sync.envoyees) setMessage(`${sync.envoyees} saisie(s) en attente envoyée(s) au serveur.`);
      const [b, r, n] = await Promise.all([api.get(`/tableau-de-bord?periode=${periode}`), api.get('/reference'), api.get('/notifications').catch(() => [])]);
      setBord(b); setReference(r); setNbNotifs(Array.isArray(n) ? n.length : 0); setErreur(null);
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Chargement impossible.');
      setEnAttente((await fileAttente()).length);
    }
  }, [periode]);
  useEffect(() => { charger(); }, [charger]);
  // Notifications push : jeton du téléphone envoyé au serveur ; une notification touchée ouvre l'écran concerné
  useEffect(() => { activerNotifications(); }, []);
  useEffect(() => surNotificationTouchee((e) => { setMessage(null); setPile((p) => [...p, e]); }), []);

  const rafraichir = async () => { setRafraichit(true); await charger(); setVersion((v) => v + 1); setRafraichit(false); };
  const aller = (e: Ecran) => { setMessage(null); setPile((p) => [...p, e]); };
  const retour = useCallback(() => { setPile((p) => p.slice(0, -1)); }, []);
  const notifier = (m: string) => { setMessage(m); fileAttente().then((f) => setEnAttente(f.length)); };
  const effacerMessage = useCallback(() => setMessage(null), []);
  const relanceFaite = async (id: number) => {
    try { await api.post(`/relances/${id}/fait`); notifier('Relance marquée comme faite.'); }
    catch (e) { setErreur(e instanceof Error ? e.message : 'Action impossible.'); }
    charger();
  };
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
  const ecran = pile[pile.length - 1];

  let contenu: React.ReactNode;
  if (ecran?.nom === 'prospect') contenu = <FicheProspect key={`p${ecran.id}-${version}`} id={ecran.id} types={reference?.types_interaction ?? []} onMessage={notifier} aller={aller} />;
  else if (ecran?.nom === 'notifications') contenu = <Notifications aller={aller} ouvrirDemandes={() => { setPile([]); setOnglet(onglets.includes('depenses') ? 'depenses' : 'accueil'); if (!onglets.includes('depenses')) aller({ nom: 'demandes' }); }} />;
  else if (ecran?.nom === 'pipeline') contenu = <Pipeline aller={aller} version={version} />;
  else if (ecran?.nom === 'opportunite') contenu = <FicheOpportunite key={ecran.id} id={ecran.id} aller={aller} onMessage={notifier} />;
  else if (ecran?.nom === 'modifierProspect') contenu = <ModifierProspect id={ecran.id} origines={reference?.origines ?? []} onTermine={terminer} />;
  else if (ecran?.nom === 'factures') contenu = <ListeFactures aller={aller} version={version} />;
  else if (ecran?.nom === 'facture') contenu = <FicheFacture key={ecran.id} id={ecran.id} onMessage={notifier} />;
  else if (ecran?.nom === 'demandes') contenu = <ListeDemandes aller={aller} version={version} onMessage={notifier} />;
  else if (ecran?.nom === 'nouveauProspect') contenu = <NouveauProspect origines={reference?.origines ?? ['Terrain']} onTermine={terminer} />;
  else if (ecran?.nom === 'projet') contenu = <FicheProjet key={`pr${ecran.id}-${version}`} id={ecran.id} aller={aller} onMessage={notifier} />;
  else if (ecran?.nom === 'tache') contenu = <FicheTache key={ecran.id} id={ecran.id} statuts={reference?.statuts_tache ?? []} aller={aller} onMessage={notifier} />;
  else if (ecran?.nom === 'gantt') contenu = <Gantt id={ecran.id} aller={aller} />;
  else if (ecran?.nom === 'interventions') contenu = <ListeInterventions aller={aller} version={version} />;
  else if (ecran?.nom === 'intervention') contenu = <FicheIntervention key={`i${ecran.id}-${version}`} id={ecran.id} onMessage={notifier} />;
  else if (ecran?.nom === 'achats') contenu = <Achats aller={aller} version={version} />;
  else if (ecran?.nom === 'commande') contenu = <FicheCommande key={`bc${ecran.id}-${version}`} id={ecran.id} aller={aller} onMessage={notifier} />;
  else if (ecran?.nom === 'nouvelleCommande') contenu = <NouvelleCommande fournisseur={ecran.fournisseur} onTermine={terminer} />;
  else if (ecran?.nom === 'factureFournisseur') contenu = <FactureFournisseur commande={ecran.commande} onTermine={terminer} />;
  else if (ecran?.nom === 'calendrier') contenu = <Calendrier aller={aller} />;
  else if (ecran?.nom === 'recherche') contenu = <Recherche aller={aller} />;
  else if (ecran?.nom === 'charge') contenu = <Charge aller={aller} />;
  else if (ecran?.nom === 'courriers') contenu = <ListeCourriers aller={aller} version={version} />;
  else if (ecran?.nom === 'courrier') contenu = <FicheCourrier key={ecran.id} id={ecran.id} reference={reference} onMessage={notifier} aller={aller} />;
  else if (ecran?.nom === 'nouveauCourrier') contenu = reference ? <NouveauCourrier key={`${ecran.sens}-${ecran.origine?.id ?? 0}`} reference={reference} sens={ecran.sens} origine={ecran.origine} onTermine={terminer} /> : <Chargement />;
  else if (ecran?.nom === 'stock') contenu = <ListeStock aller={aller} version={version} />;
  else if (ecran?.nom === 'article') contenu = <FicheArticle key={ecran.id} id={ecran.id} onMessage={notifier} />;
  else if (ecran?.nom === 'nouvelleDemande') contenu = reference ? <NouvelleDemande reference={reference} onTermine={terminer} /> : <Chargement />;
  else if (onglet === 'accueil') contenu = bord ? <Accueil d={bord} aller={aller} onglets={onglets} onRelanceFaite={relanceFaite} charge={peut('charge')} periode={periode} choisirPeriode={setPeriode} /> : erreur ? null : <Chargement />;
  else if (onglet === 'prospects') contenu = <ListeProspects aller={aller} version={version} />;
  else if (onglet === 'courrier') contenu = <ListeCourriers aller={aller} version={version} />;
  else if (onglet === 'stock') contenu = <ListeStock aller={aller} version={version} />;
  else if (onglet === 'depenses') contenu = <ListeDemandes aller={aller} version={version} onMessage={notifier} />;
  else if (onglet === 'projets') contenu = <ListeProjets aller={aller} version={version} />;
  else if (onglet === 'taches') contenu = <MesTaches aller={aller} version={version} />;
  else if (onglet === 'interventions') contenu = <ListeInterventions aller={aller} version={version} />;
  else contenu = <Compte session={session} onDeconnexion={onDeconnexion} onMessage={notifier} version={version + enAttente} />;

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top', 'left', 'right']}>
      <View style={{ paddingHorizontal: 8, minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 4 }}>
        {ecran ? (
          <Pressable onPress={retour} accessibilityRole="button" accessibilityLabel="Retour" hitSlop={6} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="chevron-left" taille={26} couleur="#fff" />
          </Pressable>
        ) : <View style={{ width: 12 }} />}
        <T accessibilityRole="header" style={{ color: '#fff', fontSize: 18, fontFamily: P.titre, flex: 1 }} numberOfLines={1}>{ecran?.nom === 'nouveauCourrier' ? (ecran.origine ? (ecran.sens === 'sortant' ? 'Réponse envoyée' : 'Réponse reçue') : ecran.sens === 'sortant' ? 'Courrier envoyé' : 'Courrier reçu') : ecran ? TITRES_ECRAN[ecran.nom] : TITRES[onglet]}</T>
        {enAttente > 0 && (
          <Pressable onPress={() => { setPile([]); setOnglet('compte'); }} accessibilityRole="button" accessibilityLabel={`${enAttente} saisie(s) en attente d'envoi`}
            style={{ flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 36, paddingHorizontal: 10, borderRadius: 18, backgroundColor: 'rgba(242,135,5,.18)', marginRight: 4 }}>
            <Icone nom="wifi-off" taille={14} couleur={C.orSurBleu} />
            <T style={{ color: C.orSurBleu, fontSize: 13, fontFamily: P.texteGras }}>{enAttente} en attente</T>
          </Pressable>
        )}
        {!ecran && (
          <Pressable onPress={() => aller({ nom: 'notifications' })} accessibilityRole="button" accessibilityLabel={nbNotifs ? `Notifications, ${nbNotifs} en attente` : 'Notifications'} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="bell" taille={22} couleur="#fff" />
            {nbNotifs > 0 && (
              <View style={{ position: 'absolute', top: 6, right: 5, minWidth: 18, height: 18, paddingHorizontal: 4, borderRadius: 9, backgroundColor: C.danger, borderWidth: 2, borderColor: C.bleu, alignItems: 'center', justifyContent: 'center' }}>
                <T style={{ color: '#fff', fontSize: 10, fontFamily: P.texteGras }}>{nbNotifs > 9 ? '9+' : nbNotifs}</T>
              </View>
            )}
          </Pressable>
        )}
        {!ecran && (
          <Pressable onPress={() => aller({ nom: 'recherche' })} accessibilityRole="button" accessibilityLabel="Rechercher" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="search" taille={22} couleur="#fff" />
          </Pressable>
        )}
      </View>
      <KeyboardAvoidingView style={{ flex: 1, backgroundColor: C.fond }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <VerrouDefilement.Provider value={setDefilable}>
        <ScrollView scrollEnabled={defilable} contentContainerStyle={[s.page, ((!ecran && ['prospects', 'depenses', 'courrier'].includes(onglet)) || ecran?.nom === 'courriers') && { paddingBottom: 110 }]} keyboardShouldPersistTaps="handled"
          refreshControl={ecran ? undefined : <RefreshControl refreshing={rafraichit} onRefresh={rafraichir} tintColor={C.bleu} colors={[C.or]} />}>
          {!ecran && onglet === 'accueil' && <Message texte={erreur} />}
          {contenu}
        </ScrollView>
        </VerrouDefilement.Provider>
        {!ecran && onglet === 'prospects' && peut('prospects', 'w') && <BoutonFlottant libelle="Nouveau prospect" icone="user-plus" onPress={() => aller({ nom: 'nouveauProspect' })} />}
        {((!ecran && onglet === 'courrier') || ecran?.nom === 'courriers') && peut('courrier', 'w') && <BoutonFlottant libelle="Enregistrer un courrier" icone="mail" onPress={() => setChoixCourrier(true)} />}
        <FeuilleChoix visible={choixCourrier} titre="Enregistrer un courrier" valeur={null as string | null} onFermer={() => setChoixCourrier(false)}
          options={[{ valeur: 'entrant', texte: 'Courrier reçu', detail: 'Le photographier et le confier à un service' }, { valeur: 'sortant', texte: 'Courrier envoyé', detail: 'Une lettre, une offre, une réponse partie de chez nous' }]}
          onChoisir={(v) => { setChoixCourrier(false); if (v) aller({ nom: 'nouveauCourrier', sens: v as 'entrant' | 'sortant' }); }} />
        {!ecran && onglet === 'depenses' && <BoutonFlottant libelle="Nouvelle demande de dépense" onPress={() => aller({ nom: 'nouvelleDemande' })} />}
        <Toast texte={message} onFin={effacerMessage} />
      </KeyboardAvoidingView>
      {!ecran && <BarreOnglets onglets={onglets} actif={onglet} icones={ICONES} libelles={LIBELLES} onChoisir={(o) => { setMessage(null); setOnglet(o); }} />}
    </SafeAreaView>
  );
}
