// Courrier : courriers confiés, fiche avec circuit, annotation et réaffectation, enregistrement d'un courrier pris en photo,
// date d'envoi et accusé de réception des courriers envoyés, lien avec la fiche d'un prospect ou d'un client
import React, { useEffect, useState } from 'react';
import { Image, Platform, Pressable, View } from 'react-native';
import { api, aujourdhui, envoyerOuDifferer, Fichier, imageProtegee, jour, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller, OrigineCourrier, TiersCourrier } from '../nav';
import { choisirPhoto } from '../photo';
import { Badge, BarreRecherche, Onglets, Bouton, C, Carte, Champ, ChampDate, Chargement, Choix, Icone, Message, NomIcone, Note, P, T, Titre, s, vibrer } from '../ui';
import { Liste } from '../cadre';
import { ListeCourriers as ListeCourriersApi , Reference , CourrierDetail, TiersResume } from '../types';

type Service = NonNullable<Reference['courrier']>['services'][number];

const TON_STATUT: Record<string, 'alerte' | 'marque' | 'ok' | 'neutre'> = { 'À traiter': 'alerte', 'En cours': 'marque', 'Traité': 'ok', 'Classé': 'neutre', 'À envoyer': 'alerte', 'Envoyé': 'ok' };
const ICONE_ETAPE: Record<string, NomIcone> = { annotation: 'edit-3', imputation: 'user', transfert: 'repeat', statut: 'check', accuse: 'check-circle' };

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
          {(c.priorite === 'Urgente' || c.retard || c.accuse_attendu || !!c.accuse_le) && (
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 }}>
              {c.priorite === 'Urgente' && <Badge ton="danger" texte="Urgent" />}
              {c.retard && <Badge ton="danger" texte={`${c.sens === 'sortant' ? 'Envoi' : 'Réponse'} en retard (${jour(c.echeance)})`} />}
              {c.accuse_attendu && <Badge ton="alerte" texte="Accusé de réception attendu" />}
              {!!c.accuse_le && c.sens === 'sortant' && <Badge ton="ok" texte={`Reçu le ${jour(c.accuse_le)}`} />}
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
  const [envoi, setEnvoi] = useState<string | null>(null);
  const [accuse, setAccuse] = useState<{ le: string; par: string; photo: Fichier | null } | null>(null);
  const services: Service[] = reference?.courrier?.services ?? [];

  function ouvrirAnnotation() {
    if (!c) return;
    setService(c.departement_id ?? null); setPersonne(c.departement_id ? c.affecte_a : null);
    setMentions([]); setTexte(''); setErreurAction(null); setOuvert(true);
  }

  async function avancer(envoyeLe?: string) {
    if (!c) return;
    setOccupe('statut'); setErreurAction(null);
    try {
      await api.post(`/courriers/${id}/suivi`, envoyeLe ? { statut: c.suivant, envoye_le: envoyeLe } : { statut: c.suivant });
      onMessage(`Courrier passé à « ${c.suivant} ».`); setEnvoi(null); await recharger();
    }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  /** Accusé de réception : date, personne qui a reçu, photo de la décharge signée (enregistré même hors ligne). */
  async function enregistrerAccuse() {
    if (!c || !accuse) return;
    setOccupe('accuse'); setErreurAction(null);
    try {
      const r = await envoyerOuDifferer(`/courriers/${id}/accuse`, { accuse_le: accuse.le, accuse_par: accuse.par.trim() }, `Accusé de réception ${c.numero}`, accuse.photo ?? undefined);
      onMessage(r.differe ? "Pas de réseau : l'accusé sera enregistré à la prochaine connexion." : 'Accusé de réception enregistré.');
      setAccuse(null); await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
    finally { setOccupe(null); }
  }

  async function photoDecharge(source: 'camera' | 'galerie') {
    if (!accuse) return;
    try { const p = await choisirPhoto(source, 'decharge'); if (p) setAccuse({ ...accuse, photo: p }); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : "Impossible d'ouvrir l'appareil photo."); }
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
  const decharge = c.decharge_image ? imageProtegee(c.decharge_image) : null;
  const sortant = c.sens === 'sortant';
  const parti = sortant && c.statut !== 'À envoyer';
  return (
    <View>
      <Carte>
        <View style={[s.ligne, { marginBottom: 6 }]}>
          <T style={[s.gras, { fontSize: 18 }]}>{c.numero}</T>
          <Badge ton={TON_STATUT[c.statut] ?? 'neutre'} texte={c.statut} />
        </View>
        <T style={{ fontSize: 16, fontFamily: P.texteMoyen, marginBottom: 6 }}>{c.objet}</T>
        <Note>{!sortant ? `Reçu le ${jour(c.date)}` : parti ? `Envoyé le ${jour(c.envoye_le ?? c.date)}` : `À envoyer · enregistré le ${jour(c.date)}`} · {sortant ? 'à' : 'de'} {c.correspondant} · {c.type}</Note>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 }}>
          {c.priorite === 'Urgente' && <Badge ton="danger" texte="Urgent" />}
          {c.confidentiel && <Badge texte="Confidentiel" />}
          {c.retard && <Badge ton="danger" texte={sortant ? 'Envoi en retard' : 'Réponse en retard'} />}
          {c.accuse_attendu && <Badge ton="alerte" texte="Accusé de réception attendu" />}
        </View>
      </Carte>

      {!ouvert && <Message texte={erreurAction} />}
      {edition && <ModifierCourrier c={c} reference={reference} onFermer={() => setEdition(false)}
        onTermine={async (m) => { setEdition(false); onMessage(m); await recharger(); }} />}

      {(c.traitable && c.suivant) || c.reaffectable || c.repondable ? (
        <View style={{ gap: 8, marginBottom: 12 }}>
          {c.reaffectable && !ouvert && <Bouton titre={c.annotable ? 'Annoter / réaffecter' : 'Réaffecter'} variante="or" icone="edit-3" onPress={ouvrirAnnotation} />}
          {c.modifiable && !edition && <Bouton titre="Modifier les informations" variante="clair" icone="edit" onPress={() => setEdition(true)} />}
          {c.accuse_attendu && c.accusable && !accuse && <Bouton titre="Enregistrer l'accusé de réception" variante="or" icone="check-circle" onPress={() => setAccuse({ le: aujourdhui(), par: '', photo: null })} />}
          {c.traitable && c.suivant === 'Envoyé' && envoi === null && <Bouton titre="Marquer « Envoyé »" variante="or" icone="send" onPress={() => setEnvoi(aujourdhui())} />}
          {c.traitable && c.suivant && c.suivant !== 'Envoyé' && <Bouton titre={`Marquer « ${c.suivant} »`} variante="clair" icone="check" charge={occupe === 'statut'} onPress={() => avancer()} />}
          {c.repondable && !ouvert && <Bouton titre={c.sens === 'entrant' ? 'Enregistrer la réponse envoyée' : 'Enregistrer la réponse reçue'} variante="clair" icone={c.sens === 'entrant' ? 'send' : 'inbox'}
            onPress={() => aller({ nom: 'nouveauCourrier', sens: c.sens === 'entrant' ? 'sortant' : 'entrant', origine: { id: c.id, numero: c.numero, objet: c.objet, correspondant: c.correspondant, tiers_id: c.tiers_id } })} />}
        </View>
      ) : null}

      {envoi !== null && (
        <Carte>
          <Titre>Envoi du courrier</Titre>
          <ChampDate libelle="Envoyé le" valeur={envoi} onChange={setEnvoi} max={aujourdhui()} />
          {c.accuse_requis && <Note>Pensez à demander une décharge signée : l'accusé de réception sera à enregistrer ensuite.</Note>}
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>
            <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setEnvoi(null)} /></View>
            <View style={{ flex: 2 }}><Bouton titre="Confirmer l'envoi" charge={occupe === 'statut'} onPress={() => avancer(envoi)} /></View>
          </View>
        </Carte>
      )}

      {accuse && (
        <Carte>
          <Titre>Accusé de réception</Titre>
          <ChampDate libelle="Reçu par le destinataire le" valeur={accuse.le} onChange={(v) => setAccuse({ ...accuse, le: v })} min={c.envoye_le ?? c.date} max={aujourdhui()} />
          <Champ libelle="Reçu par (facultatif)" value={accuse.par} onChangeText={(v) => setAccuse({ ...accuse, par: v })} placeholder="Nom de la personne qui a reçu le courrier" />
          <T style={s.libelle}>Décharge signée (facultatif)</T>
          {accuse.photo ? (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 8, marginBottom: 10 }}>
              <Image source={{ uri: accuse.photo.uri }} style={{ width: 60, height: 80, borderRadius: 8, backgroundColor: C.traitFin }} accessibilityLabel="Aperçu de la décharge" />
              <View style={{ flex: 1 }}><Note>Sera jointe à l'accusé</Note></View>
              <Pressable onPress={() => setAccuse({ ...accuse, photo: null })} accessibilityRole="button" accessibilityLabel="Retirer la photo" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}><Icone nom="x" couleur={C.texte2} /></Pressable>
            </View>
          ) : (
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 8, marginBottom: 10 }}>
              {Platform.OS !== 'web' && <View style={{ flex: 1 }}><Bouton titre="Photographier" variante="clair" icone="camera" onPress={() => photoDecharge('camera')} /></View>}
              <View style={{ flex: 1 }}><Bouton titre="Choisir une photo" variante="clair" icone="image" onPress={() => photoDecharge('galerie')} /></View>
            </View>
          )}
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 4 }}>
            <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setAccuse(null)} /></View>
            <View style={{ flex: 2 }}><Bouton titre="Enregistrer l'accusé" charge={occupe === 'accuse'} onPress={enregistrerAccuse} /></View>
          </View>
        </Carte>
      )}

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
        {sortant && <Ligne libelle="Envoi" valeur={parti ? `Parti le ${jour(c.envoye_le ?? c.date)}${c.mode ? ` · ${c.mode}` : ''}` : `À envoyer${c.echeance ? ` avant le ${jour(c.echeance)}` : ''}`} />}
        {!!c.instruction && <Ligne libelle="Dernière annotation" valeur={c.instruction} />}
        {!!c.notes && <Ligne libelle="Notes de suivi" valeur={c.notes} />}
        {!!c.reference_externe && <Ligne libelle="Référence" valeur={c.reference_externe} />}
      </Carte>

      {sortant && (
        <Carte>
          <Titre>Accusé de réception</Titre>
          <T>{c.etat_accuse ?? 'Non demandé.'}</T>
          {c.accuse_le && c.accusable && !accuse && <View style={{ marginTop: 10 }}><Bouton titre="Corriger l'accusé" variante="clair" icone="edit-2"
            onPress={() => setAccuse({ le: c.accuse_le!, par: c.accuse_par ?? '', photo: null })} /></View>}
          {!c.accuse_requis && !c.accuse_le && c.accusable && !accuse && <View style={{ marginTop: 10 }}><Bouton titre="Enregistrer un accusé" variante="clair" icone="check-circle"
            onPress={() => setAccuse({ le: aujourdhui(), par: '', photo: null })} /></View>}
          {decharge ? <Image source={decharge} resizeMode="contain" style={{ width: '100%', height: 360, borderRadius: 10, backgroundColor: C.traitFin, marginTop: 10 }} accessibilityLabel={`Décharge signée du courrier ${c.numero}`} />
            : c.decharge ? <Note>Décharge disponible sur la version web.</Note> : null}
        </Carte>
      )}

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
              : e.type === 'imputation' ? `Confié à ${e.destinataire ?? 'personne'}` : e.type === 'statut' ? `Passé à « ${e.statut} »`
              : e.type === 'accuse' ? 'Accusé de réception' : e.type === 'modification' ? 'Informations modifiées' : 'Annotation'}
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
export function NouveauCourrier({ reference, onTermine, sens = 'entrant', origine, tiers }: {
  reference: Reference | null; onTermine: (m: string) => void; sens?: 'entrant' | 'sortant'; origine?: OrigineCourrier; tiers?: TiersCourrier;
}) {
  const ref = reference?.courrier ?? { types: ['Lettre'], modes: [], services: [] };
  const sortant = sens === 'sortant';
  const [objet, setObjet] = useState(origine ? `Réponse : ${origine.objet}` : '');
  const [correspondant, setCorrespondant] = useState(origine?.correspondant ?? '');
  // Fiche prospect / client : le courrier apparaîtra dans son historique
  const [fiche, setFiche] = useState<TiersCourrier | null>(tiers ?? null);
  const [date, setDate] = useState(aujourdhui());
  const [accuseAttendu, setAccuseAttendu] = useState(false);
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
    if (!objet.trim() || (!fiche && !origine?.tiers_id && !correspondant.trim())) { setErreur(sortant ? "Indiquez l'objet et le destinataire du courrier." : "Indiquez l'objet et l'expéditeur du courrier."); return; }
    setCharge(true); setErreur(null);
    try {
      const corps: Record<string, string | number> = { sens, objet: objet.trim(), type, confidentiel: confidentiel ? 1 : 0 };
      if (correspondant.trim()) corps.correspondant = correspondant.trim();
      if (fiche) corps.tiers_id = fiche.id;
      if (mode) corps.mode = mode;
      // Un courrier « À envoyer » n'est pas encore parti : le serveur l'inscrit à la date du jour et exige l'accusé de réception
      if (!sortant || statut !== 'À envoyer') corps.date = date;
      if (sortant) {
        corps.statut = statut;
        if (statut !== 'À envoyer') corps.accuse_requis = accuseAttendu ? 1 : 0;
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
      {!origine && <ChoixFiche fiche={fiche} onChange={setFiche} />}
      {!fiche && <Champ libelle={sortant ? 'Destinataire' : 'Expéditeur'} value={correspondant} onChangeText={setCorrespondant} placeholder={sortant ? 'Port autonome de Matadi' : 'Mairie de Matadi'} />}
      <Choix libelle="Type" valeur={type} onChange={setType} options={ref.types.map((t: string) => ({ valeur: t, texte: t }))} />
      {ref.modes.length > 0 && <Choix libelle={sortant ? 'Envoyé par' : 'Arrivé par'} valeur={mode} onChange={setMode} options={[{ valeur: null, texte: 'Non précisé' }, ...ref.modes.map((m: string) => ({ valeur: m, texte: m }))]} />}
      {sortant ? (
        <>
          <Choix libelle="Ce courrier" valeur={statut} onChange={setStatut} options={[{ valeur: 'Envoyé', texte: 'Est déjà parti' }, { valeur: 'À envoyer', texte: 'Est à envoyer' }]} />
          {statut === 'À envoyer' ? (
            <View style={{ padding: 12, borderRadius: 12, backgroundColor: C.bleuClair, marginBottom: 14 }}>
              <T style={{ fontSize: 14 }}>Un accusé de réception sera exigé : après l'envoi, enregistrez sur la fiche du courrier la date de réception et la décharge signée.</T>
            </View>
          ) : (
            <>
              <ChampDate libelle="Envoyé le" valeur={date} onChange={setDate} max={aujourdhui()} />
              <Choix libelle="Accusé de réception" valeur={accuseAttendu ? 'o' : 'n'} onChange={(v) => setAccuseAttendu(v === 'o')}
                options={[{ valeur: 'n', texte: 'Non attendu' }, { valeur: 'o', texte: 'Attendu' }]} />
            </>
          )}
          <Champ libelle="Notre référence (facultatif)" value={reference_} onChangeText={setReference} placeholder="N° porté sur la lettre" />
        </>
      ) : (
        <>
          <ChampDate libelle="Reçu le" valeur={date} onChange={setDate} max={aujourdhui()} />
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

/**
 * Choix facultatif de la fiche prospect / client à laquelle le courrier appartient (recherche par nom).
 * Réservé aux profils qui voient les prospects ; sinon seul le nom libre du correspondant est saisi.
 */
function ChoixFiche({ fiche, onChange }: { fiche: TiersCourrier | null; onChange: (f: TiersCourrier | null) => void }) {
  const [q, setQ] = useState('');
  const [resultats, setResultats] = useState<TiersResume[]>([]);
  useEffect(() => {
    const texte = q.trim();
    if (texte.length < 2) { setResultats([]); return; }
    let actif = true;
    const minuterie = setTimeout(() => {
      api.get(`/prospects?q=${encodeURIComponent(texte)}`).then((r: TiersResume[]) => { if (actif) setResultats(r.slice(0, 6)); }).catch(() => { if (actif) setResultats([]); });
    }, 300);
    return () => { actif = false; clearTimeout(minuterie); };
  }, [q]);

  if (!peut('prospects')) return null;
  if (fiche) {
    return (
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 12, backgroundColor: C.bleuClair, marginBottom: 14 }}>
        <Icone nom="user" taille={18} couleur={C.bleu} />
        <View style={{ flex: 1 }}><Note>Fiche prospect / client</Note><T style={s.gras}>{fiche.nom}</T></View>
        <Pressable onPress={() => onChange(null)} accessibilityRole="button" accessibilityLabel="Retirer la fiche" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}><Icone nom="x" couleur={C.texte2} /></Pressable>
      </View>
    );
  }
  return (
    <View style={{ marginBottom: 4 }}>
      <Champ libelle="Fiche prospect ou client (facultatif)" value={q} onChangeText={setQ} placeholder="Tapez le nom pour relier le courrier à sa fiche" />
      {resultats.map((t) => (
        <Pressable key={t.id} onPress={() => { onChange({ id: t.id, nom: t.nom }); setQ(''); setResultats([]); }} accessibilityRole="button" accessibilityLabel={`Choisir ${t.nom}`}
          style={({ pressed }) => [{ paddingVertical: 10, paddingHorizontal: 12, borderBottomWidth: 1, borderColor: C.traitFin }, pressed && { opacity: 0.6 }]}>
          <T style={s.gras}>{t.nom}</T><Note>{t.type === 'client' ? 'Client' : t.type === 'prospect' ? 'Prospect' : t.type}</Note>
        </Pressable>
      ))}
    </View>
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
