// Prospects et clients : liste, création sur le terrain (même hors ligne), fiche avec échanges et relances.
import React, { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { api, aujourdhui, dansJours, envoyerOuDifferer, ErreurApi, fmt, jour, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, BarreRecherche, Bouton, C, Carte, Champ, ChampDate, Chargement, Choix, Icone, Message, NomIcone, Note, P, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { TiersResume , ProspectDetail } from '../types';

/** Liste des prospects et clients avec recherche. */
export function ListeProspects({ aller, version }: { aller: Aller; version: number }) {
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge, recharger } = useDonnees<TiersResume[]>(() => api.get(`/prospects?q=${encodeURIComponent(recherche)}`), [recherche, version]);
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger} vide="Aucune fiche ne correspond."
      entete={<>
        <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Nom, contact ou téléphone" libelle="Rechercher un prospect" />
        <Message texte={erreur} />
      </>}
      rendu={(t) => (
        <Carte onPress={() => aller({ nom: 'prospect', id: t.id })}>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{t.nom}</T><Badge ton={t.type === 'client' ? 'ok' : 'marque'} texte={t.type === 'client' ? 'Client' : 'Prospect'} /></View>
          <Note>{[t.contact, t.telephone, t.secteur].filter(Boolean).join(' · ') || 'Aucune coordonnée'}</Note>
        </Carte>
      )} />
  );
}

/** Création d'une fiche sur le terrain, avec alerte de doublon. */
export function NouveauProspect({ origines, onTermine }: { origines: string[]; onTermine: (message: string, id?: number) => void }) {
  const [f, setF] = useState({ nom: '', contact: '', telephone: '', email: '', adresse: '', secteur: '', origine: 'Terrain' });
  const [erreur, setErreur] = useState<string | null>(null);
  const [doublon, setDoublon] = useState(false);
  const [charge, setCharge] = useState(false);
  const maj = (cle: keyof typeof f) => (v: string) => setF({ ...f, [cle]: v });

  async function enregistrer(forcer = false) {
    if (!f.nom.trim()) { setErreur('Le nom est obligatoire.'); return; }
    setCharge(true); setErreur(null);
    try {
      const corps = Object.fromEntries(Object.entries({ ...f, forcer }).filter(([, v]) => v !== ''));
      const r = await envoyerOuDifferer('/prospects', corps, `Nouveau prospect : ${f.nom}`);
      onTermine(r.differe ? 'Pas de réseau : le prospect est enregistré sur le téléphone et sera envoyé à la prochaine connexion.' : 'Prospect créé.', r.donnees?.id);
    } catch (e) {
      if (e instanceof ErreurApi && e.statut === 409) setDoublon(true);
      setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.');
    } finally { setCharge(false); }
  }

  return (
    <Carte>
      <Message texte={erreur} ton={doublon ? 'alerte' : 'danger'} />
      <Champ libelle="Nom (entreprise ou particulier)" placeholder="Ex. : Hôtel Bel Horizon" icone="briefcase" value={f.nom} onChangeText={maj('nom')} />
      <Champ libelle="Personne de contact" placeholder="Ex. : Mme Kabeya" icone="user" value={f.contact} onChangeText={maj('contact')} />
      <Champ libelle="Téléphone" placeholder="+243 81 000 0000" icone="phone" value={f.telephone} onChangeText={maj('telephone')} keyboardType="phone-pad" />
      <Champ libelle="E-mail" placeholder="contact@exemple.cd" icone="mail" value={f.email} onChangeText={maj('email')} keyboardType="email-address" autoCapitalize="none" />
      <Champ libelle="Adresse" placeholder="Avenue, numéro, quartier, ville" icone="map-pin" value={f.adresse} onChangeText={maj('adresse')} />
      <Champ libelle="Secteur d'activité" placeholder="Ex. : Hôtellerie, Santé, Banque" value={f.secteur} onChangeText={maj('secteur')} />
      <Choix libelle="Origine du contact" valeur={f.origine} onChange={maj('origine')} options={origines.map((o) => ({ valeur: o, texte: o }))} />
      {doublon
        ? <Bouton titre="Ce n'est pas un doublon, créer quand même" onPress={() => enregistrer(true)} charge={charge} />
        : <Bouton titre="Enregistrer le prospect" onPress={() => enregistrer()} charge={charge} />}
    </Carte>
  );
}

/** Fiche client : appel, WhatsApp, relances, échanges, opportunités. */
export function FicheProspect({ id, types, onMessage, aller }: { id: number; types: string[]; onMessage: (m: string) => void; aller: Aller }) {
  const { donnees: t, erreur, charge, recharger } = useDonnees<ProspectDetail>(() => api.get(`/prospects/${id}`), [id]);
  const [type, setType] = useState(types[0] ?? 'Appel');
  const [compteRendu, setCompteRendu] = useState('');
  const [relance, setRelance] = useState('');
  const [echeance, setEcheance] = useState(() => dansJours(3));
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  // Échange en cours de correction (un seul à la fois)
  const [edition, setEdition] = useState<{ id: number; type: string; date: string; compte_rendu: string } | null>(null);

  async function agir(cle: string, action: () => Promise<{ differe: boolean } | void>, ok: string) {
    setOccupe(cle); setErreurAction(null);
    try {
      const r = await action();
      onMessage(r && r.differe ? 'Pas de réseau : la saisie sera envoyée à la prochaine connexion.' : ok);
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  if (!t) return charge ? <Chargement /> : <Message texte={erreur} />;
  return (
    <View>
      <Carte>
        <View style={s.ligne}><T style={[s.gras, { flex: 1, fontSize: 18 }]}>{t.nom}</T><Badge ton={t.type === 'client' ? 'ok' : 'marque'} texte={t.type === 'client' ? 'Client' : 'Prospect'} /></View>
        <Note>{[t.contact, t.secteur, t.origine].filter(Boolean).join(' · ')}</Note>
        {!!t.adresse && <Note>{t.adresse}</Note>}
        <Note>Commercial : {t.commercial ?? 'non attribué'}</Note>
        {(!!t.telephone || !!t.email) && (
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 12 }}>
            {!!t.telephone && <Contact icone="phone" libelle="Appeler" plein onPress={() => Linking.openURL(`tel:${t.telephone}`)} />}
            {!!t.telephone && <Contact icone="message-circle" libelle="WhatsApp" onPress={() => Linking.openURL(`https://wa.me/${String(t.telephone).replace(/\D/g, '')}`)} />}
            {!!t.email && <Contact icone="mail" libelle="E-mail" onPress={() => Linking.openURL(`mailto:${t.email}`)} />}
          </View>
        )}
        {t.modifiable && <View style={{ marginTop: 10 }}><Bouton titre="Modifier la fiche" variante="clair" icone="edit-2" onPress={() => aller({ nom: 'modifierProspect', id })} /></View>}
      </Carte>
      <Message texte={erreurAction} />

      <Carte>
        <Titre>Relances</Titre>
        {t.relances.length === 0 && <Message ton="alerte" texte="Aucune prochaine action planifiée pour cette fiche." />}
        {t.relances.map((r) => (
          <View key={r.id} style={[s.ligne, { marginBottom: 8 }]}>
            <View style={{ flex: 1 }}><T>{r.libelle}</T><Badge ton={r.retard ? 'danger' : 'alerte'} texte={jour(r.echeance)} /></View>
            {t.modifiable && <Bouton titre="Fait" variante="clair" charge={occupe === `r${r.id}`} onPress={() => agir(`r${r.id}`, () => api.post(`/relances/${r.id}/fait`), 'Relance marquée comme faite.')} />}
          </View>
        ))}
        {t.modifiable && (
          <View style={{ marginTop: 6 }}>
            <Champ libelle="Prochaine action" value={relance} onChangeText={setRelance} placeholder="Rappeler pour le devis" />
            <Choix libelle="Date de la relance" valeur={echeance} onChange={setEcheance}
              options={[{ valeur: aujourdhui(), texte: "Aujourd'hui" }, { valeur: dansJours(1), texte: 'Demain' }, { valeur: dansJours(3), texte: 'Dans 3 jours' }, { valeur: dansJours(7), texte: 'Dans 7 jours' }]} />
            {/* Ou n'importe quelle date, au calendrier (pas avant aujourd'hui) */}
            <ChampDate libelle="Ou une autre date" valeur={echeance} onChange={setEcheance} min={aujourdhui()} />
            <Bouton titre="Planifier la relance" variante="clair" charge={occupe === 'relance'} desactive={!relance.trim()}
              onPress={() => agir('relance', async () => { const r = await envoyerOuDifferer(`/prospects/${id}/relances`, { libelle: relance.trim(), echeance }, `Relance : ${t.nom}`); setRelance(''); setEcheance(dansJours(3)); return r; }, 'Relance planifiée.')} />
          </View>
        )}
      </Carte>

      <Carte>
        <Titre>Échanges</Titre>
        {t.modifiable && (
          <View style={{ marginBottom: 10 }}>
            <Choix libelle="Type" valeur={type} onChange={setType} options={types.map((x) => ({ valeur: x, texte: x }))} />
            <Champ libelle="Compte rendu" placeholder="Ce qui a été dit, ce qui est convenu…" value={compteRendu} onChangeText={setCompteRendu} multiline />
            <Bouton titre="Ajouter l'échange" charge={occupe === 'echange'} desactive={!compteRendu.trim()}
              onPress={() => agir('echange', async () => { const r = await envoyerOuDifferer(`/prospects/${id}/interactions`, { type, date: aujourdhui(), compte_rendu: compteRendu.trim() }, `Échange : ${t.nom}`); setCompteRendu(''); return r; }, 'Échange enregistré.')} />
          </View>
        )}
        {t.interactions.length === 0 && <Note>Aucun échange enregistré.</Note>}
        {t.interactions.map((i) => edition?.id === i.id ? (
          <View key={i.id} style={{ marginBottom: 12, padding: 12, borderRadius: 12, backgroundColor: C.fond }}>
            <Choix libelle="Type" valeur={edition.type} onChange={(v) => setEdition({ ...edition, type: v })} options={types.map((x) => ({ valeur: x, texte: x }))} />
            <ChampDate libelle="Date de l'échange" valeur={edition.date} onChange={(v) => setEdition({ ...edition, date: v })} max={aujourdhui()} />
            <Champ libelle="Compte rendu" value={edition.compte_rendu} onChangeText={(v) => setEdition({ ...edition, compte_rendu: v })} multiline />
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setEdition(null)} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Enregistrer" charge={occupe === `e${i.id}`} desactive={!edition.compte_rendu.trim()}
                onPress={() => agir(`e${i.id}`, async () => { await api.post(`/interactions/${i.id}`, { ...edition, compte_rendu: edition.compte_rendu.trim() }); setEdition(null); }, 'Échange modifié.')} /></View>
            </View>
          </View>
        ) : (
          <View key={i.id} style={{ marginBottom: 10 }}>
            <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}>
              <Badge texte={i.type} /><T style={s.gras}>{jour(i.date)}</T>
              <View style={{ flex: 1 }}><Note>{i.auteur}{i.modifie ? ' · modifié' : ''}</Note></View>
              {i.modifiable && (
                <Pressable onPress={() => setEdition({ id: i.id, type: i.type, date: i.date, compte_rendu: i.compte_rendu })} accessibilityRole="button"
                  accessibilityLabel={`Modifier l'échange du ${jour(i.date)}`} hitSlop={8} style={{ width: 40, height: 40, alignItems: 'center', justifyContent: 'center' }}>
                  <Icone nom="edit-2" taille={17} couleur={C.doux} />
                </Pressable>
              )}
            </View>
            <T>{i.compte_rendu}</T>
          </View>
        ))}
      </Carte>

      {/* Courriers, devis et factures liés à la fiche ; un courrier s'ouvre dans le registre */}
      {((t.documents?.length ?? 0) > 0 || peut('courrier', 'w')) && (
        <Carte>
          <Titre>Courriers et documents</Titre>
          {peut('courrier', 'w') && (
            <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
              <View style={{ flex: 1 }}><Bouton titre="Courrier envoyé" variante="clair" icone="upload" onPress={() => aller({ nom: 'nouveauCourrier', sens: 'sortant', tiers: { id: t.id, nom: t.nom } })} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Courrier reçu" variante="clair" icone="download" onPress={() => aller({ nom: 'nouveauCourrier', sens: 'entrant', tiers: { id: t.id, nom: t.nom } })} /></View>
            </View>
          )}
          {(t.documents?.length ?? 0) === 0 && <Note>Aucun courrier ni document pour l'instant.</Note>}
          {(t.documents ?? []).map((d, k) => {
            const contenu = (
              <>
                <View style={[s.ligne, { gap: 6 }]}>
                  <Icone nom={d.genre === 'courrier' ? 'mail' : 'file-text'} taille={16} couleur={C.doux} />
                  <T style={[s.gras, { flex: 1 }]}>{d.titre}</T>
                  {d.badge ? <Badge ton={d.ton} texte={d.badge} /> : null}
                </View>
                {d.texte ? <T>{d.texte}</T> : null}
                <Note>{[jour(d.date), d.detail].filter(Boolean).join(' · ')}</Note>
              </>
            );
            const courrierId = d.courrier_id;
            return courrierId ? (
              <Pressable key={k} onPress={() => aller({ nom: 'courrier', id: courrierId })} accessibilityRole="button" accessibilityLabel={`Ouvrir : ${d.titre}`} style={{ marginBottom: 12 }}>{contenu}</Pressable>
            ) : <View key={k} style={{ marginBottom: 12 }}>{contenu}</View>;
          })}
        </Carte>
      )}

      {t.opportunites.length > 0 && (
        <Carte>
          <Titre>Opportunités</Titre>
          {t.opportunites.map((o) => (
            <View key={o.id} style={[s.ligne, { marginBottom: 6 }]}>
              <View style={{ flex: 1 }}><T>{o.titre}</T><Note>{fmt(o.montant, o.devise)}</Note></View>
              <Badge ton={o.etape === 'Gagné' ? 'ok' : o.etape === 'Perdu' ? 'danger' : 'marque'} texte={o.etape} />
            </View>
          ))}
        </Carte>
      )}
    </View>
  );
}

/** Bouton de contact (appeler, WhatsApp, e-mail). */
function Contact({ icone, libelle, onPress, plein }: { icone: NomIcone; libelle: string; onPress: () => void; plein?: boolean }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={libelle}
      style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 12, alignItems: 'center', justifyContent: 'center', gap: 4, backgroundColor: plein ? C.bleu : C.fond, borderWidth: plein ? 0 : 1, borderColor: C.trait }, pressed && { opacity: 0.75 }]}>
      <Icone nom={icone} couleur={plein ? '#fff' : C.bleu} />
      <T style={{ fontSize: 12, fontFamily: P.texteMoyen, color: plein ? '#fff' : C.bleu }}>{libelle}</T>
    </Pressable>
  );
}
