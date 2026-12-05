// Courrier : courriers confiés, fiche avec circuit, annotation et réaffectation, enregistrement d'un courrier pris en photo
import React, { useState } from 'react';
import { Image, Platform, Pressable, View } from 'react-native';
import { api, aujourdhui, envoyerOuDifferer, Fichier, imageProtegee, jour, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller, OrigineCourrier } from '../nav';
import { choisirPhoto } from '../photo';
import { Badge, BarreRecherche, Onglets, Bouton, C, Carte, Champ, Chargement, Choix, Icone, Message, NomIcone, Note, P, T, Titre, s, vibrer } from '../ui';
import { Liste } from '../cadre';
import { ListeCourriers as ListeCourriersApi , Reference , CourrierDetail } from '../types';

type Service = NonNullable<Reference['courrier']>['services'][number];

const TON_STATUT: Record<string, 'alerte' | 'marque' | 'ok' | 'neutre'> = { 'À traiter': 'alerte', 'En cours': 'marque', 'Traité': 'ok', 'Classé': 'neutre', 'À envoyer': 'alerte', 'Envoyé': 'ok' };
const ICONE_ETAPE: Record<string, NomIcone> = { annotation: 'edit-3', imputation: 'user', transfert: 'repeat', statut: 'check' };

/** Pastilles à choix multiples (mentions d'annotation). */
function Pastilles({ options, valeurs, onChange }: { options: string[]; valeurs: string[]; onChange: (v: string[]) => void }) {
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 14 }}>
      {options.map((o) => {
        const actif = valeurs.includes(o);
        return (
          <Pressable key={o} onPress={() => { vibrer(); onChange(actif ? valeurs.filter((x) => x !== o) : [...valeurs, o]); }} accessibilityRole="checkbox" accessibilityState={{ checked: actif }} accessibilityLabel={o}
            style={[s.puce, actif && { backgroundColor: C.bleu, borderColor: C.bleu }]}>
            <T style={{ color: actif ? '#fff' : C.texte, fontSize: 14, fontFamily: actif ? P.texteMoyen : P.texte }}>{o}</T>
          </Pressable>
        );
      })}
    </View>
  );
}

/** Choix du service puis de la personne (la liste se limite au service choisi). */
function Orientation({ services, service, personne, onService, onPersonne }: {
  services: Service[]; service: number | null; personne: number | null; onService: (v: number | null) => void; onPersonne: (v: number | null) => void;
}) {
  const choisi = services.find((x) => x.id === service);
  return (
    <>
      <Choix libelle="Service" mode="feuille" valeur={service} onChange={(v) => { onService(v); onPersonne(null); }}
        options={[{ valeur: null, texte: 'Aucun service en particulier' }, ...services.map((x) => ({ valeur: x.id, texte: x.nom, detail: x.chef ? `Chef : ${x.chef}` : undefined }))]} />
      {choisi && (
        <Choix libelle="Personne" mode="feuille" valeur={personne} onChange={onPersonne}
          options={[{ valeur: null, texte: `Le chef du service${choisi.chef ? ` (${choisi.chef})` : ''}` }, ...choisi.personnes.map((p) => ({ valeur: p.id, texte: p.nom }))]} />
      )}
    </>
  );
}

/** Liste des courriers par vue (confiés à moi, mon service…), avec recherche. */
export function ListeCourriers({ aller, version }: { aller: Aller; version: number }) {
  const [vue, setVue] = useState('mes');
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge, recharger } = useDonnees<ListeCourriersApi>(() => api.get(`/courriers?vue=${vue}&q=${encodeURIComponent(recherche)}`), [vue, recherche, version]);
  return (
    <Liste donnees={donnees?.courriers} charge={charge} recharger={recharger} vide={vue === 'mes' ? 'Aucun courrier à traiter pour vous.' : 'Aucun courrier.'}
      entete={<>
        <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Numéro, objet, correspondant" libelle="Rechercher un courrier" />
        <Onglets options={(donnees?.vues ?? [{ cle: 'mes', libelle: 'Confiés à moi' }]).map((v) => ({ valeur: v.cle, texte: v.libelle }))} valeur={vue} onChange={setVue} />
        <Message texte={erreur} />
      </>}
      rendu={(c) => (
        <Carte onPress={() => aller({ nom: 'courrier', id: c.id })} accessibilityLabel={`${c.numero}, ${c.objet}`}>
          <View style={[s.ligne, { marginBottom: 4 }]}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flex: 1 }}>
              <Icone nom={c.sens === 'entrant' ? 'download' : 'upload'} taille={16} couleur={c.sens === 'entrant' ? C.bleu : C.orTexte} />
              <T style={s.gras}>{c.numero}</T>
            </View>
            <Badge ton={TON_STATUT[c.statut] ?? 'neutre'} texte={c.statut} />
          </View>
          <T style={{ fontSize: 15, marginBottom: 4 }} numberOfLines={2}>{c.confidentiel ? '🔒 ' : ''}{c.objet}</T>
          <Note>{[c.correspondant, jour(c.date), c.service, c.responsable, c.nb_reponses ? (c.sens === 'sortant' ? 'réponse reçue' : 'répondu') : null].filter(Boolean).join(' · ')}</Note>
          {(c.priorite === 'Urgente' || c.retard) && (
            <View style={{ flexDirection: 'row', gap: 6, marginTop: 6 }}>
              {c.priorite === 'Urgente' && <Badge ton="danger" texte="Urgent" />}
              {c.retard && <Badge ton="danger" texte={`Réponse en retard (${jour(c.echeance)})`} />}
            </View>
          )}
        </Carte>
      )} />
  );
}

/** Fiche d'un courrier : copie, traitement, circuit d'annotations, réponse. */
export function FicheCourrier({ id, reference, onMessage, aller }: { id: number; reference: Reference | null; onMessage: (m: string) => void; aller: Aller }) {
  const { donnees: c, erreur, charge, recharger } = useDonnees<CourrierDetail>(() => api.get(`/courriers/${id}`), [id]);
  const [ouvert, setOuvert] = useState(false);
  const [mentions, setMentions] = useState<string[]>([]);
  const [texte, setTexte] = useState('');
  const [service, setService] = useState<number | null>(null);
  const [personne, setPersonne] = useState<number | null>(null);
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [edition, setEdition] = useState(false);
  const services: Service[] = reference?.courrier?.services ?? [];

  function ouvrirAnnotation() {
    if (!c) return;
    setService(c.departement_id ?? null); setPersonne(c.departement_id ? c.affecte_a : null);
    setMentions([]); setTexte(''); setErreurAction(null); setOuvert(true);
  }

  async function avancer() {
    if (!c) return;
    setOccupe('statut'); setErreurAction(null);
    try { await api.post(`/courriers/${id}/suivi`, { statut: c.suivant }); onMessage(`Courrier passé à « ${c.suivant} ».`); await recharger(); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  async function annoter() {
    if (!c) return;
    setOccupe('annoter'); setErreurAction(null);
    try {
      const r = await api.post(`/courriers/${id}/annoter`, { mentions: c.annotable ? mentions : [], texte: c.annotable ? texte.trim() : '', departement_id: service, affecte_a: personne });
      onMessage(r.message); setOuvert(false); await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  if (!c) return charge ? <Chargement /> : <Message texte={erreur} />;
  const image = c.copie_image ? imageProtegee(c.copie_image) : null;
  return (
    <View>
      <Carte>
        <View style={[s.ligne, { marginBottom: 6 }]}>
          <T style={[s.gras, { fontSize: 18 }]}>{c.numero}</T>
          <Badge ton={TON_STATUT[c.statut] ?? 'neutre'} texte={c.statut} />
        </View>
        <T style={{ fontSize: 16, fontFamily: P.texteMoyen, marginBottom: 6 }}>{c.objet}</T>
        <Note>{c.sens === 'entrant' ? 'Reçu' : 'Envoyé'} le {jour(c.date)} · {c.sens === 'entrant' ? 'de' : 'à'} {c.correspondant} · {c.type}</Note>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 }}>
          {c.priorite === 'Urgente' && <Badge ton="danger" texte="Urgent" />}
          {c.confidentiel && <Badge texte="Confidentiel" />}
          {c.retard && <Badge ton="danger" texte="Réponse en retard" />}
        </View>
      </Carte>

      {!ouvert && <Message texte={erreurAction} />}
      {edition && <ModifierCourrier c={c} reference={reference} onFermer={() => setEdition(false)}
        onTermine={async (m) => { setEdition(false); onMessage(m); await recharger(); }} />}

      {(c.traitable && c.suivant) || c.reaffectable || c.repondable ? (
        <View style={{ gap: 8, marginBottom: 12 }}>
          {c.reaffectable && !ouvert && <Bouton titre={c.annotable ? 'Annoter / réaffecter' : 'Réaffecter'} variante="or" icone="edit-3" onPress={ouvrirAnnotation} />}
          {c.modifiable && !edition && <Bouton titre="Modifier les informations" variante="clair" icone="edit" onPress={() => setEdition(true)} />}
          {c.traitable && c.suivant && <Bouton titre={`Marquer « ${c.suivant} »`} variante="clair" icone="check" charge={occupe === 'statut'} onPress={avancer} />}
          {c.repondable && !ouvert && <Bouton titre={c.sens === 'entrant' ? 'Enregistrer la réponse envoyée' : 'Enregistrer la réponse reçue'} variante="clair" icone={c.sens === 'entrant' ? 'send' : 'inbox'}
            onPress={() => aller({ nom: 'nouveauCourrier', sens: c.sens === 'entrant' ? 'sortant' : 'entrant', origine: { id: c.id, numero: c.numero, objet: c.objet, correspondant: c.correspondant, tiers_id: c.tiers_id } })} />}
        </View>
      ) : null}

      {ouvert && (
        <Carte>
          <Titre>{c.annotable ? 'Annoter / réaffecter' : 'Réaffecter'}</Titre>
          {c.annotable && (
            <>
              <T style={s.libelle}>Mentions</T>
              <View style={{ marginTop: 6 }}><Pastilles options={reference?.courrier?.mentions ?? []} valeurs={mentions} onChange={setMentions} /></View>
              <Champ libelle="Annotation" value={texte} onChangeText={setTexte} multiline placeholder="Ex. : préparer une offre et me la soumettre" />
            </>
          )}
          <Orientation services={services} service={service} personne={personne} onService={setService} onPersonne={setPersonne} />
          <View style={{ marginTop: 10 }}><Message texte={erreurAction} /></View>
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 2 }}>
            <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setOuvert(false)} /></View>
            <View style={{ flex: 2 }}><Bouton titre="Enregistrer" charge={occupe === 'annoter'} onPress={annoter} /></View>
          </View>
        </Carte>
      )}

      <Carte>
        <Titre>Traitement</Titre>
        <Ligne libelle="Service" valeur={c.service ? `${c.service}${c.chef_service ? ` · chef : ${c.chef_service}` : ''}` : 'Aucun service en particulier'} />
        <Ligne libelle="Responsable" valeur={c.responsable ?? 'Personne'} />
        {c.sens === 'entrant' && <Ligne libelle="Réponse attendue" valeur={c.echeance ? jour(c.echeance) : 'Pas de délai'} />}
        {!!c.instruction && <Ligne libelle="Dernière annotation" valeur={c.instruction} />}
        {!!c.notes && <Ligne libelle="Notes de suivi" valeur={c.notes} />}
        {!!c.reference_externe && <Ligne libelle="Référence" valeur={c.reference_externe} />}
      </Carte>

      {c.copie && (
        <Carte>
          <Titre>Copie du courrier</Titre>
          {image ? <Image source={image} resizeMode="contain" style={{ width: '100%', height: 420, borderRadius: 10, backgroundColor: C.traitFin }} accessibilityLabel={`Copie du courrier ${c.numero}`} />
            : <Note>Copie disponible sur la version web.</Note>}
        </Carte>
      )}

      <Carte>
        <Titre>Circuit du courrier</Titre>
        <Etape icone={c.sens === 'entrant' ? 'download' : 'upload'} titre={c.sens === 'entrant' ? "Enregistré à l'arrivée" : 'Enregistré au départ'} bas={`${jour(c.enregistre_le)} · ${c.enregistre_par ?? '—'}`} />
        {c.circuit.map((e, i) => (
          <Etape key={i} icone={ICONE_ETAPE[e.type] ?? 'edit-3'}
            titre={e.type === 'transfert' ? `Transmis au service ${e.service ?? '—'}${e.destinataire ? ` · à ${e.destinataire}` : ''}`
              : e.type === 'imputation' ? `Confié à ${e.destinataire ?? 'personne'}` : e.type === 'statut' ? `Passé à « ${e.statut} »` : 'Annotation'}
            mentions={e.mentions} texte={e.texte} bas={`${e.le} · ${e.auteur ?? '—'}${e.role ? ` (${e.role})` : ''}`} />
        ))}
      </Carte>

      {(c.origine || c.reponses.length > 0) && (
        <Carte>
          <Titre>Courriers liés</Titre>
          {c.origine && <Carte onPress={() => aller({ nom: 'courrier', id: c.origine!.id })} style={{ padding: 10, marginBottom: 8 }}><Note>En réponse à</Note><T style={s.gras}>{c.origine.numero} · {c.origine.objet}</T></Carte>}
          {c.reponses.map((x) => (
            <Carte key={x.id} onPress={() => aller({ nom: 'courrier', id: x.id })} style={{ padding: 10, marginBottom: 8 }}><Note>{c.sens === 'entrant' ? 'Réponse envoyée' : 'Réponse reçue'} · {x.statut}</Note><T style={s.gras}>{x.numero} · {x.objet}</T></Carte>
          ))}
        </Carte>
      )}
    </View>
  );
}

/** Ligne libellé / valeur de la fiche. */
const Ligne = ({ libelle, valeur }: { libelle: string; valeur: string }) => (
  <View style={{ marginBottom: 10 }}><Note>{libelle}</Note><T style={{ fontSize: 15 }}>{valeur}</T></View>
);

/** Étape du circuit d'annotations. */
function Etape({ icone, titre, mentions, texte, bas }: { icone: NomIcone; titre: string; mentions?: string[]; texte?: string | null; bas: string }) {
  return (
    <View style={{ flexDirection: 'row', gap: 12, marginBottom: 14 }}>
      <View style={{ width: 32, height: 32, borderRadius: 16, backgroundColor: C.bleuClair, alignItems: 'center', justifyContent: 'center' }}><Icone nom={icone} taille={16} couleur={C.bleu} /></View>
      <View style={{ flex: 1, gap: 3 }}>
        <T style={{ fontFamily: P.texteGras, fontSize: 14 }}>{titre}</T>
        {!!mentions?.length && <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 4 }}>{mentions.map((m) => <Badge key={m} ton={m === 'Urgent' || m === 'Me voir' ? 'danger' : 'marque'} texte={m} />)}</View>}
        {!!texte && <T style={{ fontSize: 14, lineHeight: 20 }}>{texte}</T>}
        <Note>{bas}</Note>
      </View>
    </View>
  );
}

/** Enregistrement d'un courrier reçu ou envoyé (photo de la copie, même hors ligne). */
export function NouveauCourrier({ reference, onTermine, sens = 'entrant', origine }: { reference: Reference | null; onTermine: (m: string) => void; sens?: 'entrant' | 'sortant'; origine?: OrigineCourrier }) {
  const ref = reference?.courrier ?? { types: ['Lettre'], modes: [], services: [] };
  const sortant = sens === 'sortant';
  const [objet, setObjet] = useState(origine ? `Réponse : ${origine.objet}` : '');
  const [correspondant, setCorrespondant] = useState(origine?.correspondant ?? '');
  const [reference_, setReference] = useState('');
  const [statut, setStatut] = useState('Envoyé');
  const [type, setType] = useState<string>(ref.types[0] ?? 'Lettre');
  const [mode, setMode] = useState<string | null>(null);
  const [urgent, setUrgent] = useState(false);
  const [confidentiel, setConfidentiel] = useState(false);
  const [service, setService] = useState<number | null>(null);
  const [personne, setPersonne] = useState<number | null>(null);
  const [consigne, setConsigne] = useState('');
  const [photo, setPhoto] = useState<Fichier | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);

  async function photographier(source: 'camera' | 'galerie') {
    setErreur(null);
    try { const p = await choisirPhoto(source, 'courrier'); if (p) setPhoto(p); }
    catch (e) { setErreur(e instanceof Error ? e.message : "Impossible d'ouvrir l'appareil photo."); }
  }

  async function enregistrer() {
    if (!objet.trim() || !correspondant.trim()) { setErreur(sortant ? "Indiquez l'objet et le destinataire du courrier." : "Indiquez l'objet et l'expéditeur du courrier."); return; }
    setCharge(true); setErreur(null);
    try {
      const corps: Record<string, string | number> = { sens, date: aujourdhui(), objet: objet.trim(), correspondant: correspondant.trim(), type, confidentiel: confidentiel ? 1 : 0 };
      if (mode) corps.mode = mode;
      if (sortant) {
        corps.statut = statut;
        if (reference_.trim()) corps.reference_externe = reference_.trim();
        if (origine) { corps.reponse_a = origine.id; if (origine.tiers_id) corps.tiers_id = origine.tiers_id; }
      } else {
        corps.priorite = urgent ? 'Urgente' : 'Normale';
        if (service) corps.departement_id = service;
        if (personne) corps.affecte_a = personne;
        if (consigne.trim()) corps.instruction = consigne.trim();
      }
      const libelle = origine ? `Réponse au courrier ${origine.numero}` : `${sortant ? 'Courrier envoyé' : 'Courrier reçu'} : ${objet.trim()}`;
      const r = await envoyerOuDifferer('/courriers', corps, libelle, photo ?? undefined);
      onTermine(r.differe ? 'Pas de réseau : le courrier sera enregistré à la prochaine connexion.'
        : origine ? (sortant ? `Réponse ${r.donnees.numero} enregistrée : le courrier ${origine.numero} passe en « Traité ».` : `Réponse reçue ${r.donnees.numero} enregistrée et reliée au courrier ${origine.numero}.`)
        : `Courrier ${r.donnees.numero} enregistré.`);
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
    finally { setCharge(false); }
  }

  return (
    <Carte>
      {origine && <View style={{ padding: 12, borderRadius: 12, backgroundColor: C.bleuClair, marginBottom: 14 }}><Note>En réponse à</Note><T style={s.gras}>{origine.numero} · {origine.objet}</T></View>}
      <Message texte={erreur} />
      <T style={s.libelle}>{sortant ? 'Copie du courrier envoyé (facultatif)' : 'Copie du courrier'}</T>
      {photo ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 8, marginBottom: 14 }}>
          <Image source={{ uri: photo.uri }} style={{ width: 72, height: 96, borderRadius: 8, backgroundColor: C.traitFin }} accessibilityLabel="Aperçu du courrier" />
          <View style={{ flex: 1 }}><T style={{ fontFamily: P.texteMoyen, fontSize: 14 }} numberOfLines={1}>{photo.nom}</T><Note>Sera jointe au courrier</Note></View>
          <Pressable onPress={() => setPhoto(null)} accessibilityRole="button" accessibilityLabel="Retirer la photo" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}><Icone nom="x" couleur={C.texte2} /></Pressable>
        </View>
      ) : (
        <View style={{ flexDirection: 'row', gap: 8, marginTop: 8, marginBottom: 14 }}>
          {Platform.OS !== 'web' && (
            <Pressable onPress={() => photographier('camera')} accessibilityRole="button" accessibilityLabel="Photographier le courrier"
              style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 12, borderWidth: 1.5, borderStyle: 'dashed', borderColor: C.pointille, alignItems: 'center', justifyContent: 'center', gap: 4 }, pressed && { opacity: 0.7 }]}>
              <Icone nom="camera" couleur={C.bleu} /><T style={{ fontSize: 13, fontFamily: P.texteMoyen }}>Photographier</T>
            </Pressable>
          )}
          <Pressable onPress={() => photographier('galerie')} accessibilityRole="button" accessibilityLabel="Choisir une photo existante"
            style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 12, borderWidth: 1.5, borderStyle: 'dashed', borderColor: C.pointille, alignItems: 'center', justifyContent: 'center', gap: 4 }, pressed && { opacity: 0.7 }]}>
            <Icone nom="image" couleur={C.bleu} /><T style={{ fontSize: 13, fontFamily: P.texteMoyen }}>Choisir une photo</T>
          </Pressable>
        </View>
      )}
      <Champ libelle="Objet" value={objet} onChangeText={setObjet} placeholder={sortant ? 'Envoi de notre offre technique et financière' : 'Demande de devis pour des caméras'} />
      <Champ libelle={sortant ? 'Destinataire' : 'Expéditeur'} value={correspondant} onChangeText={setCorrespondant} placeholder={sortant ? 'Port autonome de Matadi' : 'Mairie de Matadi'} />
      <Choix libelle="Type" valeur={type} onChange={setType} options={ref.types.map((t: string) => ({ valeur: t, texte: t }))} />
      {ref.modes.length > 0 && <Choix libelle={sortant ? 'Envoyé par' : 'Arrivé par'} valeur={mode} onChange={setMode} options={[{ valeur: null, texte: 'Non précisé' }, ...ref.modes.map((m: string) => ({ valeur: m, texte: m }))]} />}
      {sortant ? (
        <>
          <Choix libelle="État" valeur={statut} onChange={setStatut} options={[{ valeur: 'Envoyé', texte: 'Déjà envoyé' }, { valeur: 'À envoyer', texte: 'À envoyer' }]} />
          <Champ libelle="Notre référence (facultatif)" value={reference_} onChangeText={setReference} placeholder="N° porté sur la lettre" />
        </>
      ) : (
        <>
          <Choix libelle="Priorité" valeur={urgent ? 'u' : 'n'} onChange={(v) => setUrgent(v === 'u')} options={[{ valeur: 'n', texte: 'Normale' }, { valeur: 'u', texte: 'Urgente' }]} />
          <Orientation services={ref.services} service={service} personne={personne} onService={setService} onPersonne={setPersonne} />
          <Champ libelle="Consigne (facultatif)" placeholder="Ex. : préparer un devis pour la direction" value={consigne} onChangeText={setConsigne} multiline />
        </>
      )}
      <Choix libelle="Confidentialité" valeur={confidentiel ? 'c' : 'n'} onChange={(v) => setConfidentiel(v === 'c')}
        options={[{ valeur: 'n', texte: 'Normal' }, { valeur: 'c', texte: 'Confidentiel' }]} />
      <Bouton titre={origine ? 'Enregistrer la réponse' : 'Enregistrer le courrier'} icone="check" charge={charge} onPress={enregistrer} />
    </Carte>
  );
}

/** Le courrier est-il accessible sur ce profil ? (pour les raccourcis) */
export const voitCourrier = () => peut('courrier');

/** Correction des informations d'un courrier déjà enregistré (objet, correspondant, référence, type, mode). */
function ModifierCourrier({ c, reference, onFermer, onTermine }: { c: CourrierDetail; reference: Reference | null; onFermer: () => void; onTermine: (m: string) => void }) {
  const ref = reference?.courrier ?? { types: [c.type], modes: [] };
  const [objet, setObjet] = useState<string>(c.objet);
  const [correspondant, setCorrespondant] = useState<string>(c.correspondant_libre ?? '');
  const [reference_, setReference] = useState<string>(c.reference_externe ?? '');
  const [type, setType] = useState<string>(c.type);
  const [mode, setMode] = useState<string | null>(c.mode ?? null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);

  async function enregistrer() {
    if (!objet.trim() || (!c.tiers_id && !correspondant.trim())) { setErreur("Indiquez l'objet et le correspondant du courrier."); return; }
    setCharge(true); setErreur(null);
    try {
      // Les champs non affichés sont renvoyés tels quels (date, fiche du correspondant, projet, consigne)
      await api.post(`/courriers/${c.id}/modifier`, { date: c.date, type, tiers_id: c.tiers_id, correspondant: correspondant.trim() || null, objet: objet.trim(),
        reference_externe: reference_.trim() || null, date_document: c.date_document, mode, projet_id: c.projet_id, instruction: c.instruction });
      onTermine('Courrier modifié.');
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
    finally { setCharge(false); }
  }

  return (
    <Carte>
      <Titre>Modifier le courrier</Titre>
      <Message texte={erreur} />
      <Champ libelle="Objet" value={objet} onChangeText={setObjet} />
      {c.tiers_id ? <Note>{c.sens === 'entrant' ? 'Expéditeur' : 'Destinataire'} : {c.correspondant} (fiche client)</Note>
        : <Champ libelle={c.sens === 'entrant' ? 'Expéditeur' : 'Destinataire'} value={correspondant} onChangeText={setCorrespondant} />}
      <Champ libelle={c.sens === 'entrant' ? 'Référence du courrier' : 'Notre référence'} value={reference_} onChangeText={setReference} placeholder="N° porté sur le courrier" />
      <Choix libelle="Type" valeur={type} onChange={setType} options={ref.types.map((x: string) => ({ valeur: x, texte: x }))} />
      {ref.modes?.length > 0 && <Choix libelle="Mode" valeur={mode} onChange={setMode} options={[{ valeur: null, texte: '—' }, ...ref.modes.map((x: string) => ({ valeur: x, texte: x }))]} />}
      <View style={{ flexDirection: 'row', gap: 8, marginTop: 4 }}>
        <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={onFermer} /></View>
        <View style={{ flex: 2 }}><Bouton titre="Enregistrer" charge={charge} onPress={enregistrer} /></View>
      </View>
    </Carte>
  );
}
