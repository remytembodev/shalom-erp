// Application du client (espace client) : ses projets, l'avancement étape par étape, les photos du chantier,
// ses documents et factures, et les échanges avec l'équipe. Aucune donnée interne : seulement l'API /client.
// Navigation simple (une pile d'écrans en mémoire) : un client n'a que quelques écrans.
import * as DocumentPicker from 'expo-document-picker';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { KeyboardAvoidingView, useKeyboardState } from 'react-native-keyboard-controller';
import { BackHandler, Image, Linking, Modal, Pressable, RefreshControl, ScrollView, Switch, TextInput, View } from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import Svg, { Circle } from 'react-native-svg';
import { api, ErreurApi, Fichier, fmt, jour, pluriel, ProfilClient, rafraichirProfil, remplacerJeton, Session, sessionCourante } from '../api';
import { useDonnees } from '../hooks';
import { activerNotifications, surNotificationClient } from '../notifications';
import { choisirPhoto } from '../photo';
import { Badge, Barre, Bouton, C, Carte, Champ, Chargement, Icone, Message, NomIcone, Note, P, T, Titre, Toast, vibrer } from '../ui';

// --- Données renvoyées par l'API /client ---
type EtapeClient = { nom: string; etat: 'terminee' | 'en_cours' | 'a_venir'; avancement: number; debut: string | null; fin: string | null };
type ResumeProjet = { id: number; nom: string; statut: string; avancement: number; etape: string | null; etapes: { total: number; terminees: number }; debut: string | null; fin: string | null; photo: string | null; non_lus: number };
type Actualite = { id: number; texte: string; date: string; photos: string[] };
type FactureClient = { id: number; numero: string; date: string | null; echeance: string | null; montant: number; paye: number; reste: number; statut: string; en_retard: boolean; devise: string; lien: string };
type DetailProjet = {
  projet: { id: number; nom: string; statut: string; avancement: number; debut: string | null; fin: string | null; chef: { nom: string } | null; non_lus: number };
  etapes: EtapeClient[]; etape_actuelle: EtapeClient | null; jalons: { nom: string; echeance: string | null; atteint: boolean }[];
  actualites: Actualite[]; documents: { id: number; nom: string; date: string | null; lien: string }[];
  finances: { devise: string; contrat: number; facture: number; paye: number; reste: number; devis: { id: number; numero: string; date: string | null; total: number; statut: string; lien: string } | null; factures: FactureClient[] };
};
type MessageClient = { id: number; moi: boolean; client: boolean; auteur: string; texte: string | null; supprime: boolean; date: string; fichier: { nom: string; image: boolean; vocal: boolean; duree: number | null; lien: string } | null };

type Onglet = 'avancement' | 'actualites' | 'documents' | 'echanges';
type Vue = { nom: 'projets' } | { nom: 'projet'; id: number; onglet?: Onglet } | { nom: 'compte' };

const ETATS: Record<EtapeClient['etat'], [string, 'ok' | 'alerte' | 'neutre']> = { terminee: ['Terminée', 'ok'], en_cours: ['En cours', 'alerte'], a_venir: ['À venir', 'neutre'] };
const ONGLETS: { cle: Onglet; texte: string; icone: NomIcone }[] = [
  { cle: 'avancement', texte: 'Avancement', icone: 'trending-up' }, { cle: 'actualites', texte: 'Photos', icone: 'image' },
  { cle: 'documents', texte: 'Documents', icone: 'file-text' }, { cle: 'echanges', texte: 'Échanges', icone: 'message-circle' },
];
const dateLongue = (iso: string) => new Date(iso).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
const heure = (iso: string) => new Date(iso).toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const message = (e: unknown) => (e instanceof Error ? e.message : 'Action impossible.');

/** Racine de l'application client : pile d'écrans, notifications du téléphone, bouton retour d'Android. */
export default function EspaceClient({ session, onDeconnexion }: { session: Session; onDeconnexion: () => void }) {
  const [pile, setPile] = useState<Vue[]>([{ nom: 'projets' }]);
  const [toast, setToast] = useState<string | null>(null);
  const vue = pile[pile.length - 1]!;
  const aller = useCallback((v: Vue) => setPile((p) => [...p, v]), []);
  const retour = useCallback(() => setPile((p) => (p.length > 1 ? p.slice(0, -1) : p)), []);

  useEffect(() => { activerNotifications(); }, []);
  // Une notification touchée ouvre le projet concerné, sur le bon onglet
  useEffect(() => surNotificationClient((id, onglet) => setPile([{ nom: 'projets' }, { nom: 'projet', id, onglet: onglet as Onglet | undefined }])), []);
  useEffect(() => {
    const a = BackHandler.addEventListener('hardwareBackPress', () => { if (pile.length > 1) { retour(); return true; } return false; });
    return () => a.remove();
  }, [pile.length, retour]);

  const titre = vue.nom === 'compte' ? 'Mon compte' : vue.nom === 'projet' ? 'Mon projet' : 'Mes projets';
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top', 'left', 'right']}>
      <View style={{ paddingHorizontal: 8, minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 4 }}>
        {pile.length > 1 ? (
          <Pressable onPress={retour} accessibilityRole="button" accessibilityLabel="Retour" hitSlop={6} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="chevron-left" taille={26} couleur="#fff" />
          </Pressable>
        ) : <View style={{ width: 12 }} />}
        <View style={{ flex: 1 }}>
          <T accessibilityRole="header" style={{ color: '#fff', fontSize: 18, fontFamily: P.titre }} numberOfLines={1}>{titre}</T>
          <T style={{ color: C.orSurBleu, fontSize: 12, fontFamily: P.texteMoyen }} numberOfLines={1}>Espace client · {session.entreprise}</T>
        </View>
        {vue.nom !== 'compte' && (
          <Pressable onPress={() => aller({ nom: 'compte' })} accessibilityRole="button" accessibilityLabel="Mon compte" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="user" taille={22} couleur="#fff" />
          </Pressable>
        )}
      </View>
      <View style={{ flex: 1, backgroundColor: C.fond }}>
        {vue.nom === 'projets' && <ListeProjetsClient aller={aller} remplacer={(v) => setPile([v])} />}
        {vue.nom === 'projet' && <ProjetClient key={vue.id} id={vue.id} ongletInitial={vue.onglet} onMessage={setToast} />}
        {vue.nom === 'compte' && <CompteClient session={session} onDeconnexion={onDeconnexion} onMessage={setToast} />}
        <Toast texte={toast} onFin={() => setToast(null)} />
      </View>
    </SafeAreaView>
  );
}

/** Projets du client ; s'il n'en a qu'un, il s'ouvre directement. */
function ListeProjetsClient({ aller, remplacer }: { aller: (v: Vue) => void; remplacer: (v: Vue) => void }) {
  const { donnees, erreur, charge, recharger } = useDonnees<{ projets: ResumeProjet[] }>(() => api.get('/client/projets'));
  const deja = useRef(false);
  useEffect(() => {
    if (donnees?.projets.length === 1 && !deja.current) { deja.current = true; remplacer({ nom: 'projet', id: donnees.projets[0]!.id }); }
  }, [donnees, remplacer]);
  const nom = sessionCourante()?.client?.nom ?? '';
  return (
    <Defilement recharger={recharger}>
      <Titre>Bonjour {nom.split(' ')[0]}</Titre>
      <Note>Suivez l'avancement de vos projets.</Note>
      <Message texte={erreur} />
      {charge && !donnees ? <Chargement /> : donnees?.projets.length === 0 ? (
        <Carte><T>Aucun projet n'est encore partagé avec vous. Votre chef de projet vous préviendra dès qu'il le sera.</T></Carte>
      ) : donnees?.projets.map((p) => (
        <Carte key={p.id} onPress={() => aller({ nom: 'projet', id: p.id })} accessibilityLabel={`${p.nom}, ${p.avancement} %`} style={{ gap: 10 }}>
          {p.photo && <Image source={{ uri: p.photo }} style={{ width: '100%', height: 140, borderRadius: 12, backgroundColor: C.piste }} resizeMode="cover" />}
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <T style={{ flex: 1, fontFamily: P.titre, fontSize: 17 }} numberOfLines={2}>{p.nom}</T>
            {p.non_lus > 0 && <Badge texte={pluriel(p.non_lus, 'message(s)')} ton="alerte" />}
            <Badge texte={p.statut} ton={p.statut === 'Terminé' ? 'ok' : 'marque'} />
          </View>
          <Barre pct={p.avancement} ton="alerte" />
          <Note>{[`${p.avancement} %`, p.etape && `Étape : ${p.etape}`, p.fin && `Fin prévue : ${jour(p.fin)}`].filter(Boolean).join(' · ')}</Note>
        </Carte>
      ))}
    </Defilement>
  );
}

/** Page défilante avec « tirer pour actualiser ». */
function Defilement({ children, recharger }: { children: React.ReactNode; recharger?: () => Promise<unknown> }) {
  const [rafraichit, setRafraichit] = useState(false);
  return (
    <ScrollView contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 40 }} keyboardShouldPersistTaps="handled"
      refreshControl={recharger ? <RefreshControl refreshing={rafraichit} tintColor={C.bleu} colors={[C.or]} onRefresh={async () => { setRafraichit(true); try { await recharger(); } finally { setRafraichit(false); } }} /> : undefined}>
      {children}
    </ScrollView>
  );
}

/** Anneau d'avancement (pourcentage au centre). */
function Anneau({ pct, taille = 92 }: { pct: number; taille?: number }) {
  const r = (taille - 12) / 2;
  const tour = 2 * Math.PI * r;
  return (
    <View style={{ width: taille, height: taille, alignItems: 'center', justifyContent: 'center' }} accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: 100, now: pct }}>
      <Svg width={taille} height={taille} style={{ position: 'absolute', transform: [{ rotate: '-90deg' }] }}>
        <Circle cx={taille / 2} cy={taille / 2} r={r} stroke={C.piste} strokeWidth={10} fill="none" />
        <Circle cx={taille / 2} cy={taille / 2} r={r} stroke={C.or} strokeWidth={10} fill="none" strokeLinecap="round" strokeDasharray={`${tour}`} strokeDashoffset={tour * (1 - Math.max(0, Math.min(100, pct)) / 100)} />
      </Svg>
      <T style={{ fontFamily: P.titre, fontSize: 22 }}>{pct}<T style={{ fontSize: 13, fontFamily: P.titre }}>%</T></T>
    </View>
  );
}

/** Un projet : en-tête (avancement, étape actuelle) et quatre onglets. */
function ProjetClient({ id, ongletInitial, onMessage }: { id: number; ongletInitial?: Onglet; onMessage: (m: string) => void }) {
  const [onglet, setOnglet] = useState<Onglet>(ongletInitial ?? 'avancement');
  const { donnees: d, erreur, recharger } = useDonnees<DetailProjet>(() => api.get(`/client/projets/${id}`), [id]);
  const [photo, setPhoto] = useState<string | null>(null);
  if (!d) return <View style={{ padding: 16 }}><Message texte={erreur} />{!erreur && <Chargement />}</View>;
  const p = d.projet;
  const a = d.etape_actuelle;

  const entete = (
    <>
      <Carte style={{ gap: 12 }}>
        <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 8 }}>
          <T style={{ flex: 1, fontFamily: P.titre, fontSize: 19 }}>{p.nom}</T>
          <Badge texte={p.statut} ton={p.statut === 'Terminé' ? 'ok' : 'marque'} />
        </View>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 16 }}>
          <Anneau pct={p.avancement} />
          <View style={{ flex: 1, gap: 2 }}>
            {a && <T style={{ fontSize: 11, letterSpacing: 0.8, color: C.orTexte, fontFamily: P.texteGras }}>{a.etat === 'en_cours' ? 'ÉTAPE EN COURS' : a.etat === 'a_venir' ? 'PROCHAINE ÉTAPE' : 'DERNIÈRE ÉTAPE'}</T>}
            {a && <T style={{ fontFamily: P.titre, fontSize: 16 }}>{a.nom}</T>}
            {(p.debut || p.fin) && <Note>{[p.debut && `Début : ${jour(p.debut)}`, p.fin && `Fin prévue : ${jour(p.fin)}`].filter(Boolean).join(' · ')}</Note>}
            {p.chef && <Note>Chef de projet : {p.chef.nom}</Note>}
          </View>
        </View>
      </Carte>
      <View style={{ flexDirection: 'row', backgroundColor: '#fff', borderRadius: 14, borderWidth: 1, borderColor: C.trait, padding: 4, gap: 4 }} accessibilityRole="tablist">
        {ONGLETS.map((o) => {
          const actif = o.cle === onglet;
          return (
            <Pressable key={o.cle} onPress={() => setOnglet(o.cle)} accessibilityRole="tab" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
              style={{ flex: 1, minHeight: 48, borderRadius: 10, alignItems: 'center', justifyContent: 'center', gap: 2, backgroundColor: actif ? C.bleu : 'transparent' }}>
              <Icone nom={o.icone} taille={17} couleur={actif ? '#fff' : C.texte2} />
              <T style={{ fontSize: 11, fontFamily: P.texteGras, color: actif ? '#fff' : C.texte2 }} numberOfLines={1}>{o.texte}</T>
              {o.cle === 'echanges' && p.non_lus > 0 && <View style={{ position: 'absolute', top: 4, right: 8, minWidth: 16, height: 16, borderRadius: 8, backgroundColor: C.or, alignItems: 'center', justifyContent: 'center' }}><T style={{ fontSize: 10, fontFamily: P.texteGras }}>{p.non_lus}</T></View>}
            </Pressable>
          );
        })}
      </View>
    </>
  );

  if (onglet === 'echanges') return <Echanges id={id} entete={entete} onLu={recharger} />;
  return (
    <>
      <Defilement recharger={recharger}>
        {entete}
        <Message texte={erreur} />
        {onglet === 'avancement' && <Avancement d={d} voirTout={() => setOnglet('actualites')} onPhoto={setPhoto} />}
        {onglet === 'actualites' && <Actualites projet={id} premieres={d.actualites} onPhoto={setPhoto} />}
        {onglet === 'documents' && <Documents d={d} onMessage={onMessage} />}
      </Defilement>
      <Modal visible={!!photo} transparent animationType="fade" onRequestClose={() => setPhoto(null)}>
        <Pressable onPress={() => setPhoto(null)} accessibilityLabel="Fermer la photo" style={{ flex: 1, backgroundColor: 'rgba(5,12,24,.92)', alignItems: 'center', justifyContent: 'center' }}>
          {photo && <Image source={{ uri: photo }} style={{ width: '100%', height: '80%' }} resizeMode="contain" accessibilityLabel="Photo du chantier" />}
        </Pressable>
      </Modal>
    </>
  );
}

/** Frise des étapes, grandes dates et dernières nouvelles. */
function Avancement({ d, voirTout, onPhoto }: { d: DetailProjet; voirTout: () => void; onPhoto: (u: string) => void }) {
  return (
    <>
      <Carte>
        <T style={{ fontFamily: P.titre, fontSize: 16, marginBottom: 12 }}>Les étapes du projet</T>
        {d.etapes.length === 0 ? <Note>Le planning détaillé sera bientôt disponible.</Note> : d.etapes.map((e, i) => {
          const [libelle, ton] = ETATS[e.etat];
          const derniere = i === d.etapes.length - 1;
          return (
            <View key={i} style={{ flexDirection: 'row', gap: 12 }}>
              <View style={{ alignItems: 'center', width: 30 }}>
                <View style={{ width: 30, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center',
                  backgroundColor: e.etat === 'terminee' ? C.ok : e.etat === 'en_cours' ? C.or : C.piste, borderWidth: e.etat === 'en_cours' ? 3 : 0, borderColor: C.orPastille }}>
                  {e.etat === 'terminee' ? <Icone nom="check" taille={16} couleur="#fff" /> : <T style={{ fontSize: 13, fontFamily: P.texteGras, color: e.etat === 'en_cours' ? C.bleu : C.doux }}>{i + 1}</T>}
                </View>
                {!derniere && <View style={{ width: 2, flex: 1, minHeight: 18, backgroundColor: e.etat === 'terminee' ? C.ok : C.trait }} />}
              </View>
              <View style={{ flex: 1, paddingBottom: derniere ? 0 : 16, gap: 4 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <T style={{ fontFamily: P.texteGras, color: e.etat === 'a_venir' ? C.texte2 : C.texte, flexShrink: 1 }}>{e.nom}</T>
                  <Badge texte={libelle} ton={ton} />
                </View>
                {e.etat !== 'a_venir' && <Barre pct={e.avancement} ton="alerte" />}
                {(e.debut || e.fin) && <Note>{[e.debut && jour(e.debut), e.fin && jour(e.fin)].filter(Boolean).join(' → ')}{e.etat !== 'a_venir' ? ` · ${e.avancement} %` : ''}</Note>}
              </View>
            </View>
          );
        })}
      </Carte>
      {d.jalons.length > 0 && (
        <Carte style={{ gap: 8 }}>
          <T style={{ fontFamily: P.titre, fontSize: 16 }}>Les grandes dates</T>
          {d.jalons.map((j, i) => (
            <View key={i} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <Badge texte={j.atteint ? 'Atteint' : 'Prévu'} ton={j.atteint ? 'ok' : 'neutre'} />
              <T style={{ flex: 1 }}>{j.nom}</T>
              <Note>{jour(j.echeance)}</Note>
            </View>
          ))}
        </Carte>
      )}
      <Carte style={{ gap: 10 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          <T style={{ fontFamily: P.titre, fontSize: 16, flex: 1 }}>Dernières nouvelles</T>
          {d.actualites.length > 0 && <Bouton titre="Tout voir" variante="tertiaire" onPress={voirTout} />}
        </View>
        {d.actualites.length === 0 ? <Note>Les photos et nouvelles du chantier apparaîtront ici.</Note>
          : d.actualites.slice(0, 2).map((x) => <ActualiteVue key={x.id} a={x} onPhoto={onPhoto} />)}
      </Carte>
    </>
  );
}

function ActualiteVue({ a, onPhoto }: { a: Actualite; onPhoto: (u: string) => void }) {
  return (
    <View style={{ gap: 8, paddingTop: 4 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icone nom="calendar" taille={14} couleur={C.doux} /><Note>{dateLongue(a.date)}</Note></View>
      <T style={{ lineHeight: 22 }}>{a.texte}</T>
      {a.photos.length > 0 && (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
          {a.photos.map((u, i) => (
            <Pressable key={i} onPress={() => onPhoto(u)} accessibilityRole="imagebutton" accessibilityLabel={`Agrandir la photo ${i + 1}`}
              style={{ width: a.photos.length === 1 ? '100%' : '48.5%', aspectRatio: a.photos.length === 1 ? 4 / 3 : 1, borderRadius: 10, overflow: 'hidden', backgroundColor: C.piste }}>
              <Image source={{ uri: u }} style={{ width: '100%', height: '100%' }} resizeMode="cover" />
            </Pressable>
          ))}
        </View>
      )}
    </View>
  );
}

/** Toutes les actualités, chargées par pages de 20. */
function Actualites({ projet, premieres, onPhoto }: { projet: number; premieres: Actualite[]; onPhoto: (u: string) => void }) {
  const [liste, setListe] = useState(premieres);
  const [fin, setFin] = useState(premieres.length < 20);
  const [charge, setCharge] = useState(false);
  useEffect(() => { setListe(premieres); setFin(premieres.length < 20); }, [premieres]);
  async function suite() {
    setCharge(true);
    try {
      const r: { actualites: Actualite[] } = await api.get(`/client/projets/${projet}/actualites?avant=${liste[liste.length - 1]!.id}`);
      setListe((l) => [...l, ...r.actualites]); if (r.actualites.length < 20) setFin(true);
    } catch { /* on réessaiera */ } finally { setCharge(false); }
  }
  if (!liste.length) return <Carte><Note>Aucune actualité pour le moment. Vous serez prévenu dès que l'équipe en publiera.</Note></Carte>;
  return (
    <>
      {liste.map((a) => <Carte key={a.id}><ActualiteVue a={a} onPhoto={onPhoto} /></Carte>)}
      {!fin && <Bouton titre="Voir les plus anciennes" variante="clair" onPress={suite} charge={charge} />}
    </>
  );
}

/** Ligne d'un fichier à ouvrir (devis, facture, document). */
function LigneFichier({ icone, titre, detail, lien, badge, onOuvrir }: { icone: NomIcone; titre: string; detail: string; lien: string; badge?: React.ReactNode; onOuvrir: (lien: string) => void }) {
  return (
    <Pressable onPress={() => onOuvrir(lien)} accessibilityRole="link" accessibilityLabel={`Ouvrir ${titre}`}
      style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderTopWidth: 1, borderTopColor: C.traitFin, opacity: pressed ? 0.6 : 1 })}>
      <View style={{ width: 40, height: 40, borderRadius: 10, backgroundColor: C.bleuClair, alignItems: 'center', justifyContent: 'center' }}><Icone nom={icone} taille={20} couleur={C.bleu} /></View>
      <View style={{ flex: 1, gap: 3, alignItems: 'flex-start' }}>
        <T style={{ fontFamily: P.texteGras }}>{titre}</T>
        <Note>{detail}</Note>
        {badge}
      </View>
      <Icone nom="download" taille={20} couleur={C.doux} />
    </Pressable>
  );
}

/** Chiffre de la situation financière. */
function Chiffre({ libelle, valeur, devise, ton }: { libelle: string; valeur: number; devise: string; ton?: string }) {
  return (
    <View style={{ flexBasis: '47%', flexGrow: 1, backgroundColor: C.fond, borderRadius: 12, padding: 12 }}>
      <Note>{libelle}</Note>
      <T style={{ fontFamily: P.titre, fontSize: 16, color: ton ?? C.texte }}>{fmt(valeur, devise)}</T>
    </View>
  );
}

/** Situation financière, devis et factures (PDF), documents partagés. */
function Documents({ d, onMessage }: { d: DetailProjet; onMessage: (m: string) => void }) {
  const f = d.finances;
  const ouvrir = (lien: string) => { Linking.openURL(lien).catch(() => onMessage('Impossible d\'ouvrir ce fichier.')); };
  return (
    <>
      <Carte style={{ gap: 10 }}>
        <T style={{ fontFamily: P.titre, fontSize: 16 }}>Situation financière</T>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
          {f.contrat > 0 && <Chiffre devise={f.devise} libelle="Montant du contrat" valeur={f.contrat} />}
          <Chiffre devise={f.devise} libelle="Facturé" valeur={f.facture} />
          <Chiffre devise={f.devise} libelle="Payé" valeur={f.paye} ton={C.ok} />
          <Chiffre devise={f.devise} libelle="Reste à payer" valeur={f.reste} ton={f.reste > 0 ? C.orTexte : C.ok} />
        </View>
      </Carte>
      <Carte>
        <T style={{ fontFamily: P.titre, fontSize: 16, marginBottom: 6 }}>Devis et factures</T>
        {f.devis && <LigneFichier onOuvrir={ouvrir} icone="file-text" titre={`Devis ${f.devis.numero}`} detail={`${jour(f.devis.date)} · ${fmt(f.devis.total, f.devise)} · ${f.devis.statut}`} lien={f.devis.lien} />}
        {f.factures.map((x) => (
          <LigneFichier onOuvrir={ouvrir} key={x.id} icone="file-text" titre={`Facture ${x.numero}`} lien={x.lien}
            detail={`${jour(x.date)} · ${fmt(x.montant, x.devise)} · payé ${fmt(x.paye, x.devise)}${x.reste > 0 ? ` · reste ${fmt(x.reste, x.devise)}` : ''}`}
            badge={<Badge texte={x.reste <= 0 ? 'Payée' : x.en_retard ? `En retard (échéance ${jour(x.echeance)})` : `À payer${x.echeance ? ` avant le ${jour(x.echeance)}` : ''}`} ton={x.reste <= 0 ? 'ok' : x.en_retard ? 'danger' : 'alerte'} />} />
        ))}
        {!f.devis && !f.factures.length && <Note>Aucun devis ni facture pour le moment.</Note>}
      </Carte>
      <Carte>
        <T style={{ fontFamily: P.titre, fontSize: 16, marginBottom: 6 }}>Documents du projet</T>
        {d.documents.length === 0 ? <Note>Aucun document partagé pour le moment.</Note>
          : d.documents.map((x) => <LigneFichier onOuvrir={ouvrir} key={x.id} icone="paperclip" titre={x.nom} detail={`Ajouté le ${jour(x.date)}`} lien={x.lien} />)}
      </Carte>
    </>
  );
}

/** Échanges avec l'équipe : fil de messages et zone de saisie (texte, photo ou document). */
function Echanges({ id, entete, onLu }: { id: number; entete: React.ReactNode; onLu: () => void }) {
  const marges = useSafeAreaInsets();
  const { donnees, erreur, recharger } = useDonnees<{ messages: MessageClient[] }>(() => api.get(`/client/projets/${id}/echanges`), [id]);
  const [texte, setTexte] = useState('');
  const [piece, setPiece] = useState<Fichier | null>(null);
  const [envoi, setEnvoi] = useState(false);
  const [erreurEnvoi, setErreurEnvoi] = useState<string | null>(null);
  const defil = useRef<React.ComponentRef<typeof ScrollView>>(null);
  const clavierOuvert = useKeyboardState((k) => k.isVisible);
  const luUneFois = useRef(false);
  useEffect(() => { if (donnees && !luUneFois.current) { luUneFois.current = true; onLu(); } }, [donnees, onLu]);
  // Le fil se met à jour tout seul pendant que l'écran est ouvert
  useEffect(() => { const t = setInterval(() => { recharger(); }, 20000); return () => clearInterval(t); }, [recharger]);

  async function joindre(source: 'camera' | 'galerie' | 'document') {
    try {
      if (source === 'document') {
        const r = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true, multiple: false });
        if (!r.canceled && r.assets?.[0]) setPiece({ uri: r.assets[0].uri, nom: r.assets[0].name, type: r.assets[0].mimeType ?? 'application/octet-stream' });
      } else {
        const ph = await choisirPhoto(source, 'photo');
        if (ph) setPiece(ph);
      }
    } catch (e) { setErreurEnvoi(message(e)); }
  }
  async function envoyer() {
    if (!texte.trim() && !piece) return;
    setEnvoi(true); setErreurEnvoi(null);
    try {
      await api.envoyer(`/client/projets/${id}/echanges`, { texte: texte.trim() }, piece);
      setTexte(''); setPiece(null); vibrer('succes'); await recharger();
      setTimeout(() => defil.current?.scrollToEnd({ animated: true }), 150);
    } catch (e) { setErreurEnvoi(e instanceof ErreurApi || e instanceof Error ? e.message : 'Envoi impossible.'); vibrer('erreur'); }
    finally { setEnvoi(false); }
  }

  return (
    // Le clavier remonte la zone d'écriture (position réelle à l'écran, barre de titre comprise)
    <KeyboardAvoidingView behavior="padding" automaticOffset style={{ flex: 1 }}>
      <ScrollView ref={defil} contentContainerStyle={{ padding: 16, gap: 10 }} onContentSizeChange={() => defil.current?.scrollToEnd({ animated: false })} keyboardShouldPersistTaps="handled">
        {entete}
        <Message texte={erreur} />
        <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}><Icone nom="info" taille={14} couleur={C.doux} /><Note>Vos messages arrivent à votre chef de projet et à la direction.</Note></View>
        {!donnees ? <Chargement /> : donnees.messages.length === 0 ? <Note>Pas encore d'échange. Posez votre question, l'équipe vous répondra ici.</Note>
          : donnees.messages.map((m) => (
            <View key={m.id} style={{ alignSelf: m.moi ? 'flex-end' : 'flex-start', maxWidth: '86%', alignItems: m.moi ? 'flex-end' : 'flex-start' }}>
              <T style={{ fontSize: 11, color: C.doux, marginHorizontal: 6, marginBottom: 2 }}>{m.moi ? 'Vous' : m.auteur} · {heure(m.date)}</T>
              <View style={{ backgroundColor: m.moi ? C.bleu : '#fff', borderWidth: m.moi ? 0 : 1, borderColor: C.traitFin, borderRadius: 16, borderBottomRightRadius: m.moi ? 4 : 16, borderBottomLeftRadius: m.moi ? 16 : 4, padding: 10, gap: 6 }}>
                {m.supprime ? <T style={{ fontStyle: 'italic', color: m.moi ? C.menuTexte : C.doux }}>Message supprimé</T> : (
                  <>
                    {m.fichier?.image && <Pressable onPress={() => Linking.openURL(m.fichier!.lien)}><Image source={{ uri: m.fichier.lien }} style={{ width: 220, height: 180, borderRadius: 10, backgroundColor: C.piste }} resizeMode="cover" accessibilityLabel={m.fichier.nom} /></Pressable>}
                    {m.fichier && !m.fichier.image && (
                      <Pressable onPress={() => Linking.openURL(m.fichier!.lien)} accessibilityRole="link" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                        <Icone nom={m.fichier.vocal ? 'play-circle' : 'paperclip'} taille={18} couleur={m.moi ? '#fff' : C.bleu} />
                        <T style={{ color: m.moi ? '#fff' : C.bleu, fontFamily: P.texteGras, flexShrink: 1 }} numberOfLines={1}>{m.fichier.vocal ? 'Message vocal' : m.fichier.nom}</T>
                      </Pressable>
                    )}
                    {!!m.texte && <T style={{ color: m.moi ? '#fff' : C.texte, lineHeight: 21 }}>{m.texte}</T>}
                  </>
                )}
              </View>
            </View>
          ))}
      </ScrollView>
      <View style={{ backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: C.trait, padding: 10, paddingBottom: 10 + (clavierOuvert ? 0 : marges.bottom), gap: 8 }}>
        <Message texte={erreurEnvoi} />
        {piece && (
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: C.fond, borderRadius: 10, padding: 8 }}>
            {piece.type.startsWith('image/') ? <Image source={{ uri: piece.uri }} style={{ width: 40, height: 40, borderRadius: 6 }} /> : <Icone nom="paperclip" taille={18} />}
            <T style={{ flex: 1 }} numberOfLines={1}>{piece.nom}</T>
            <Pressable onPress={() => setPiece(null)} accessibilityRole="button" accessibilityLabel="Retirer la pièce jointe" hitSlop={8}><Icone nom="x" taille={18} couleur={C.doux} /></Pressable>
          </View>
        )}
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 6 }}>
          {([['camera', 'camera', 'Prendre une photo'], ['galerie', 'image', 'Choisir une photo'], ['document', 'paperclip', 'Joindre un document']] as const).map(([src, ic, lib]) => (
            <Pressable key={src} onPress={() => joindre(src)} accessibilityRole="button" accessibilityLabel={lib} style={{ width: 40, height: 44, alignItems: 'center', justifyContent: 'center' }}>
              <Icone nom={ic} taille={21} couleur={C.texte2} />
            </Pressable>
          ))}
          <TextInput value={texte} onChangeText={setTexte} placeholder="Écrire à l'équipe…" placeholderTextColor={C.doux} multiline maxLength={5000} accessibilityLabel="Votre message"
            style={{ flex: 1, minHeight: 44, maxHeight: 120, borderWidth: 1, borderColor: C.champ, borderRadius: 22, paddingHorizontal: 14, paddingVertical: 10, fontFamily: P.texte, fontSize: 15, color: C.texte }} />
          <Pressable onPress={envoyer} disabled={envoi || (!texte.trim() && !piece)} accessibilityRole="button" accessibilityLabel="Envoyer"
            style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: envoi || (!texte.trim() && !piece) ? C.desactive : C.or, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="send" taille={19} couleur={C.bleu} />
          </Pressable>
        </View>
      </View>
    </KeyboardAvoidingView>
  );
}

/** Mon compte : informations, notifications, mot de passe, déconnexion. */
function CompteClient({ session, onDeconnexion, onMessage }: { session: Session; onDeconnexion: () => void; onMessage: (m: string) => void }) {
  const [c, setC] = useState<ProfilClient | undefined>(session.client);
  const [actuel, setActuel] = useState('');
  const [nouveau, setNouveau] = useState('');
  const [confirme, setConfirme] = useState('');
  const [charge, setCharge] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  useEffect(() => { rafraichirProfil().then(() => setC(sessionCourante()?.client)); }, []);

  async function preference(cle: 'notifications_email' | 'notifications_push', v: boolean) {
    if (!c) return;
    setC({ ...c, [cle]: v });
    try { const r = await api.post('/client/notifications', { ...c, [cle]: v }); setC(r.client); }
    catch (e) { onMessage(message(e)); }
  }
  async function changer() {
    setErreur(null);
    if (nouveau.length < 8) { setErreur('Le mot de passe doit faire au moins 8 caractères.'); return; }
    if (nouveau !== confirme) { setErreur('Les deux mots de passe ne sont pas identiques.'); return; }
    setCharge(true);
    try {
      // Le serveur ferme toutes les sessions et renvoie un nouveau jeton pour ce téléphone
      const r = await api.post('/client/mot-de-passe', { actuel, password: nouveau, password_confirmation: confirme });
      if (r?.token) await remplacerJeton(r.token);
      activerNotifications(); // le serveur a retiré les téléphones inscrits : celui-ci se réinscrit
      setActuel(''); setNouveau(''); setConfirme(''); onMessage('Mot de passe changé.');
    } catch (e) { setErreur(message(e)); } finally { setCharge(false); }
  }

  return (
    <Defilement>
      <Carte style={{ gap: 6 }}>
        <T style={{ fontFamily: P.titre, fontSize: 17 }}>{c?.nom}</T>
        <Note>{c?.email}</Note>
        {!!c?.telephone && <Note>{c.telephone}</Note>}
        {!!c?.societe && <Note>{c.societe}</Note>}
        <Note>Pour modifier ces informations, écrivez à votre chef de projet.</Note>
      </Carte>
      <Carte style={{ gap: 12 }}>
        <T style={{ fontFamily: P.titre, fontSize: 16 }}>Notifications</T>
        {([['notifications_push', 'Sur ce téléphone', 'Nouvelles du chantier et réponses de l\'équipe'], ['notifications_email', 'Par e-mail', 'Un e-mail à chaque nouvelle']] as const).map(([cle, titre, detail]) => (
          <View key={cle} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
            <View style={{ flex: 1 }}><T style={{ fontFamily: P.texteGras }}>{titre}</T><Note>{detail}</Note></View>
            <Switch value={!!c?.[cle]} onValueChange={(v) => preference(cle, v)} trackColor={{ true: C.or, false: C.gris }} thumbColor="#fff" accessibilityLabel={titre} />
          </View>
        ))}
      </Carte>
      <Carte style={{ gap: 10 }}>
        <T style={{ fontFamily: P.titre, fontSize: 16 }}>Changer mon mot de passe</T>
        <Message texte={erreur} />
        <Champ libelle="Mot de passe actuel" value={actuel} onChangeText={setActuel} secureTextEntry autoComplete="current-password" />
        <Champ libelle="Nouveau mot de passe (8 caractères au moins)" value={nouveau} onChangeText={setNouveau} secureTextEntry autoComplete="new-password" />
        <Champ libelle="Confirmez le nouveau mot de passe" value={confirme} onChangeText={setConfirme} secureTextEntry autoComplete="new-password" />
        <Bouton titre="Changer le mot de passe" variante="clair" onPress={changer} charge={charge} desactive={!actuel || !nouveau} />
      </Carte>
      <Bouton titre="Se déconnecter" icone="log-out" variante="danger" onPress={onDeconnexion} />
    </Defilement>
  );
}
