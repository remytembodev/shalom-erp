import React, { useState } from 'react';
import { Text, View } from 'react-native';
import { api, envoyerOuDifferer, fmt, jour, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Bouton, Carte, Champ, Chargement, Choix, Message, Note, P, T, s } from '../ui';

const TON: Record<string, 'alerte' | 'marque' | 'danger' | 'ok'> = { 'En attente': 'alerte', 'Approuvée': 'marque', 'Rejetée': 'danger', 'Payée': 'ok' };

export function ListeDemandes({ aller, version, onMessage }: { aller: Aller; version: number; onMessage: (m: string) => void }) {
  const { donnees, erreur, charge, recharger } = useDonnees<any[]>(() => api.get('/demandes'), [version]);
  const [occupe, setOccupe] = useState<number | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function decider(id: number, decision: string) {
    setOccupe(id); setErreurAction(null);
    try { await api.post(`/demandes/${id}/decision`, { decision }); onMessage(`Demande ${decision.toLowerCase()}.`); await recharger(); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  return (
    <View>
      <View style={{ marginBottom: 12 }}><Bouton titre="Nouvelle demande de dépense" variante="or" icone="plus" onPress={() => aller({ nom: 'nouvelleDemande' })} /></View>
      <Message texte={erreur ?? erreurAction} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && <Note>Aucune demande.</Note>}
      {donnees?.map((d) => (
        <Carte key={d.id}>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{fmt(d.montant, d.devise)}</T><Badge ton={TON[d.statut] ?? 'alerte'} texte={d.statut} /></View>
          <T>{d.motif}</T>
          <Note>{[jour(d.date), d.demandeur, d.projet].filter(Boolean).join(' · ')}</Note>
          {d.statut === 'En attente' && peut('valider') && (
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>
              <View style={{ flex: 1 }}><Bouton titre="Approuver" charge={occupe === d.id} onPress={() => decider(d.id, 'Approuvée')} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Rejeter" variante="danger" desactive={occupe === d.id} onPress={() => decider(d.id, 'Rejetée')} /></View>
            </View>
          )}
        </Carte>
      ))}
    </View>
  );
}

export function NouvelleDemande({ reference, onTermine }: { reference: any; onTermine: (message: string) => void }) {
  const [montant, setMontant] = useState('');
  const [devise, setDevise] = useState('USD');
  const [motif, setMotif] = useState('');
  const [projet, setProjet] = useState<number | null>(null);
  const [poste, setPoste] = useState<string | null>(null);
  const [categorie, setCategorie] = useState<number | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);

  async function envoyer() {
    const m = parseFloat(montant.replace(/\s/g, '').replace(',', '.'));
    if (!(m > 0) || !motif.trim()) { setErreur('Indiquez un montant supérieur à zéro et un motif.'); return; }
    setCharge(true); setErreur(null);
    try {
      const corps: any = { montant: m, devise, motif: motif.trim() };
      if (projet) corps.projet_id = projet;
      if (projet && poste) corps.poste = poste;
      if (categorie) corps.categorie_id = categorie;
      const r = await envoyerOuDifferer('/demandes', corps, `Demande de dépense : ${motif.trim()}`);
      onTermine(r.differe ? 'Pas de réseau : la demande sera envoyée à la prochaine connexion.'
        : r.donnees.statut === 'Approuvée' ? 'Demande approuvée automatiquement (sous le seuil).' : 'Demande transmise à la direction pour validation.');
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Envoi impossible.'); }
    finally { setCharge(false); }
  }

  return (
    <Carte>
      <Message texte={erreur} />
      <Champ libelle="Montant" value={montant} onChangeText={setMontant} keyboardType="decimal-pad" />
      <Choix libelle="Devise" valeur={devise} onChange={setDevise} options={reference.devises.map((d: string) => ({ valeur: d, texte: d }))} />
      <Champ libelle="Motif" value={motif} onChangeText={setMotif} multiline />
      <Choix libelle="Catégorie" valeur={categorie} onChange={setCategorie} options={[{ valeur: null, texte: 'Aucune' }, ...reference.categories.map((c: any) => ({ valeur: c.id, texte: c.nom }))]} />
      <Choix libelle="Projet" valeur={projet} onChange={setProjet} options={[{ valeur: null, texte: 'Aucun' }, ...reference.projets.map((p: any) => ({ valeur: p.id, texte: p.nom }))]} />
      {projet !== null && <Choix libelle="Poste budgétaire" valeur={poste} onChange={setPoste} options={[{ valeur: null, texte: 'Non précisé' }, ...reference.postes.map((p: string) => ({ valeur: p, texte: p }))]} />}
      <Note>Jusqu'à {fmt(reference.seuil_validation_usd, 'USD')}, la demande est approuvée d'office. Au-delà, la direction doit la valider.</Note>
      <View style={{ height: 10 }} />
      <Bouton titre="Envoyer la demande" variante="or" onPress={envoyer} charge={charge} />
    </Carte>
  );
}
