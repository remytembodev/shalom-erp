import React, { useState } from 'react';
import { Linking, Text, TextInput, View } from 'react-native';
import { api, aujourdhui, dansJours, envoyerOuDifferer, ErreurApi, fmt, jour, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Bouton, Carte, Champ, Chargement, Choix, Message, Note, s, Titre } from '../ui';

export function ListeProspects({ aller, version }: { aller: Aller; version: number }) {
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge } = useDonnees<any[]>(() => api.get(`/prospects?q=${encodeURIComponent(recherche)}`), [recherche, version]);
  return (
    <View>
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
        <TextInput value={q} onChangeText={setQ} onSubmitEditing={() => setRecherche(q)} placeholder="Nom, contact ou téléphone" returnKeyType="search"
          accessibilityLabel="Rechercher un prospect" style={[s.champ, { flex: 1, marginTop: 0 }]} placeholderTextColor="#9aa8a4" />
        <Bouton titre="Chercher" variante="clair" onPress={() => setRecherche(q)} />
      </View>
      {peut('prospects', 'w') && <View style={{ marginBottom: 12 }}><Bouton titre="Nouveau prospect" onPress={() => aller({ nom: 'nouveauProspect' })} /></View>}
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && <Note>Aucune fiche ne correspond.</Note>}
      {donnees?.map((t) => (
        <Carte key={t.id} onPress={() => aller({ nom: 'prospect', id: t.id })}>
          <View style={s.ligne}><Text style={[s.gras, { flex: 1 }]}>{t.nom}</Text><Badge ton={t.type === 'client' ? 'ok' : 'marque'} texte={t.type === 'client' ? 'Client' : 'Prospect'} /></View>
          <Note>{[t.contact, t.telephone, t.secteur].filter(Boolean).join(' · ') || 'Aucune coordonnée'}</Note>
        </Carte>
      ))}
    </View>
  );
}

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
      <Champ libelle="Nom (entreprise ou particulier)" value={f.nom} onChangeText={maj('nom')} />
      <Champ libelle="Personne de contact" value={f.contact} onChangeText={maj('contact')} />
      <Champ libelle="Téléphone" value={f.telephone} onChangeText={maj('telephone')} keyboardType="phone-pad" />
      <Champ libelle="E-mail" value={f.email} onChangeText={maj('email')} keyboardType="email-address" autoCapitalize="none" />
      <Champ libelle="Adresse" value={f.adresse} onChangeText={maj('adresse')} />
      <Champ libelle="Secteur d'activité" value={f.secteur} onChangeText={maj('secteur')} />
      <Choix libelle="Origine du contact" valeur={f.origine} onChange={maj('origine')} options={origines.map((o) => ({ valeur: o, texte: o }))} />
      {doublon
        ? <Bouton titre="Ce n'est pas un doublon, créer quand même" onPress={() => enregistrer(true)} charge={charge} />
        : <Bouton titre="Enregistrer le prospect" onPress={() => enregistrer()} charge={charge} />}
    </Carte>
  );
}

export function FicheProspect({ id, types, onMessage }: { id: number; types: string[]; onMessage: (m: string) => void }) {
  const { donnees: t, erreur, charge, recharger } = useDonnees<any>(() => api.get(`/prospects/${id}`), [id]);
  const [type, setType] = useState(types[0] ?? 'Appel');
  const [compteRendu, setCompteRendu] = useState('');
  const [relance, setRelance] = useState('');
  const [delai, setDelai] = useState(3);
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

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
        <View style={s.ligne}><Text style={[s.gras, { flex: 1, fontSize: 18 }]}>{t.nom}</Text><Badge ton={t.type === 'client' ? 'ok' : 'marque'} texte={t.type === 'client' ? 'Client' : 'Prospect'} /></View>
        <Note>{[t.contact, t.secteur, t.origine].filter(Boolean).join(' · ')}</Note>
        {!!t.adresse && <Note>{t.adresse}</Note>}
        <Note>Commercial : {t.commercial ?? 'non attribué'}</Note>
        {!!t.telephone && <View style={{ marginTop: 10 }}><Bouton titre={`Appeler ${t.telephone}`} variante="clair" onPress={() => Linking.openURL(`tel:${t.telephone}`)} /></View>}
      </Carte>
      <Message texte={erreurAction} />

      <Carte>
        <Titre>Relances</Titre>
        {t.relances.length === 0 && <Message ton="alerte" texte="Aucune prochaine action planifiée pour cette fiche." />}
        {t.relances.map((r: any) => (
          <View key={r.id} style={[s.ligne, { marginBottom: 8 }]}>
            <View style={{ flex: 1 }}><Text>{r.libelle}</Text><Badge ton={r.retard ? 'danger' : 'alerte'} texte={jour(r.echeance)} /></View>
            {t.modifiable && <Bouton titre="Fait" variante="clair" charge={occupe === `r${r.id}`} onPress={() => agir(`r${r.id}`, () => api.post(`/relances/${r.id}/fait`), 'Relance marquée comme faite.')} />}
          </View>
        ))}
        {t.modifiable && (
          <View style={{ marginTop: 6 }}>
            <Champ libelle="Prochaine action" value={relance} onChangeText={setRelance} placeholder="Rappeler pour le devis" />
            <Choix libelle="Échéance" valeur={delai} onChange={setDelai} options={[{ valeur: 0, texte: "Aujourd'hui" }, { valeur: 1, texte: 'Demain' }, { valeur: 3, texte: 'Dans 3 jours' }, { valeur: 7, texte: 'Dans 7 jours' }]} />
            <Bouton titre="Planifier la relance" variante="clair" charge={occupe === 'relance'} desactive={!relance.trim()}
              onPress={() => agir('relance', async () => { const r = await envoyerOuDifferer(`/prospects/${id}/relances`, { libelle: relance.trim(), echeance: dansJours(delai) }, `Relance : ${t.nom}`); setRelance(''); return r; }, 'Relance planifiée.')} />
          </View>
        )}
      </Carte>

      <Carte>
        <Titre>Échanges</Titre>
        {t.modifiable && (
          <View style={{ marginBottom: 10 }}>
            <Choix libelle="Type" valeur={type} onChange={setType} options={types.map((x) => ({ valeur: x, texte: x }))} />
            <Champ libelle="Compte rendu" value={compteRendu} onChangeText={setCompteRendu} multiline />
            <Bouton titre="Ajouter l'échange" charge={occupe === 'echange'} desactive={!compteRendu.trim()}
              onPress={() => agir('echange', async () => { const r = await envoyerOuDifferer(`/prospects/${id}/interactions`, { type, date: aujourdhui(), compte_rendu: compteRendu.trim() }, `Échange : ${t.nom}`); setCompteRendu(''); return r; }, 'Échange enregistré.')} />
          </View>
        )}
        {t.interactions.length === 0 && <Note>Aucun échange enregistré.</Note>}
        {t.interactions.map((i: any) => (
          <View key={i.id} style={{ marginBottom: 10 }}>
            <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><Badge texte={i.type} /><Text style={s.gras}>{jour(i.date)}</Text><Note>{i.auteur}</Note></View>
            <Text>{i.compte_rendu}</Text>
          </View>
        ))}
      </Carte>

      {t.opportunites.length > 0 && (
        <Carte>
          <Titre>Opportunités</Titre>
          {t.opportunites.map((o: any) => (
            <View key={o.id} style={[s.ligne, { marginBottom: 6 }]}>
              <View style={{ flex: 1 }}><Text>{o.titre}</Text><Note>{fmt(o.montant, o.devise)}</Note></View>
              <Badge ton={o.etape === 'Gagné' ? 'ok' : o.etape === 'Perdu' ? 'danger' : 'marque'} texte={o.etape} />
            </View>
          ))}
          <Note>Les devis et le changement d'étape se font sur la version web.</Note>
        </Carte>
      )}
    </View>
  );
}
