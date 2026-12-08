// Projets : liste des projets visibles et fiche d'un projet (tâches, jalons, chiffres selon les droits, ajout de tâches pour le chef du projet).
import React, { useState } from 'react';
import { View } from 'react-native';
import { api, dansJours, envoyerOuDifferer, fmt, jour, pluriel } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Barre, Bouton, Carte, Champ, Chargement, Choix, Message, Note, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { ProjetResume , Projet } from '../types';

const TON: Record<string, 'marque' | 'ok' | 'alerte' | 'neutre'> = { 'En cours': 'marque', 'Terminé': 'ok', 'Suspendu': 'alerte' };

/** Liste des projets visibles. */
export function ListeProjets({ aller, version }: { aller: Aller; version: number }) {
  const { donnees, erreur, charge, recharger } = useDonnees<ProjetResume[]>(() => api.get('/projets'), [version]);
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger} vide="Aucun projet." entete={<Message texte={erreur} />}
      rendu={(p) => (
        <Carte onPress={() => aller({ nom: 'projet', id: p.id })}>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{p.nom}</T><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
          <Note>{[p.client, p.fin ? 'fin prévue ' + jour(p.fin) : null].filter(Boolean).join(' · ')}</Note>
          <Barre pct={p.avancement} />
          <View style={s.ligne}><Note>Avancement {p.avancement} %</Note>{p.retards > 0 && <Badge ton="danger" texte={pluriel(p.retards, 'tâche(s) en retard')} />}</View>
        </Carte>
      )} />
  );
}

/** Fiche d'un projet : tâches, jalons, chiffres selon les droits. */
export function FicheProjet({ id, aller, onMessage }: { id: number; aller: Aller; onMessage?: (m: string) => void }) {
  const { donnees: p, erreur, charge, recharger } = useDonnees<Projet>(() => api.get(`/projets/${id}`), [id]);
  const [ajout, setAjout] = useState(false);

  if (!p) return charge ? <Chargement /> : <Message texte={erreur} />;
  const f = p.finances;
  return (
    <View>
      <Carte>
        <View style={s.ligne}><T style={[s.gras, { flex: 1, fontSize: 18 }]}>{p.nom}</T><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
        <Note>{[p.client, p.chef ? 'Chef de projet : ' + p.chef : null].filter(Boolean).join(' · ')}</Note>
        <Note>{jour(p.debut)} → {jour(p.fin)}</Note>
        <Barre pct={p.avancement} />
        <Note>Avancement {p.avancement} %</Note>
        <View style={{ marginTop: 10 }}><Bouton titre="Voir le diagramme de Gantt" variante="clair" onPress={() => aller({ nom: 'gantt', id })} /></View>
      </Carte>

      {f && (
        <Carte>
          <Titre>Finances ({f.devise})</Titre>
          {f.alerte && <Message ton={f.alerte === 'depasse' ? 'danger' : 'alerte'} texte={f.alerte === 'depasse' ? 'Le budget est dépassé.' : '80 % du budget est consommé.'} />}
          {/* Marges : prévue (contrat − budget), estimée à la fin, résultat à date (facturé − coûts engagés) ; en rouge si négatives */}
          {([['Contrat', f.contrat], ['Facturé', f.facture], ['Encaissé', f.encaisse], ['Budget', f.budget], ['Coûts engagés', f.couts ?? f.depenses],
            ['Marge prévue', f.marge_prevue], ['Marge estimée à la fin', f.marge_finale], ['Résultat à date', f.resultat ?? f.marge]] as [string, number | null | undefined][])
            .filter(([, v]) => v !== undefined)
            .map(([l, v]) => (
              <View key={l} style={[s.ligne, { paddingVertical: 3 }]}><Note>{l}</Note>
                <T style={[s.gras, { fontVariant: ['tabular-nums'] }, typeof v === 'number' && v < 0 && l !== 'Contrat' ? { color: '#B42318' } : null]}>{v === null ? '—' : fmt(v as number)}</T></View>
            ))}
          <Note>Le résultat à date est normalement négatif en début de projet : lisez-le avec l'avancement.</Note>
        </Carte>
      )}

      <Carte>
        <View style={s.ligne}>
          <View style={{ flex: 1 }}><Titre>Tâches</Titre></View>
          {p.modifiable && !ajout && <Bouton titre="Ajouter" icone="plus" variante="clair" onPress={() => setAjout(true)} />}
        </View>
        {ajout && <NouvelleTache projet={p} onFermer={() => setAjout(false)}
          onTermine={(m) => { setAjout(false); onMessage?.(m); recharger(); }} />}
        <Note>Touchez une tâche pour changer son état, commenter ou saisir du temps.</Note>
        {p.taches.length === 0 && <Note>Aucune tâche.</Note>}
        {p.taches.map((t) => (
          <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 10, marginBottom: 8 }}>
            <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{t.titre}</T><Badge ton={t.statut === 'Terminé' ? 'ok' : t.statut === 'En cours' ? 'marque' : 'neutre'} texte={t.statut} /></View>
            <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginTop: 4 }}>
              <Note>{[t.responsable ?? 'Non attribuée', t.echeance ? jour(t.echeance) : null].filter(Boolean).join(' · ')}</Note>
              {t.retard && <Badge ton="danger" texte="En retard" />}
              {t.bloquee && <Badge texte="En attente d'une autre tâche" />}
              {t.priorite === 'Haute' && <Badge ton="alerte" texte="Priorité haute" />}
            </View>
          </Carte>
        ))}
      </Carte>

      {p.jalons.length > 0 && (
        <Carte>
          <Titre>Jalons</Titre>
          {p.jalons.map((j) => (
            <View key={j.id} style={[s.ligne, { marginBottom: 6 }]}>
              <View style={{ flex: 1 }}><T>{j.nom}</T><Note>{jour(j.echeance)}</Note></View>
              <Badge ton={j.atteint ? 'ok' : 'neutre'} texte={j.atteint ? 'Atteint' : 'À venir'} />
            </View>
          ))}
        </Carte>
      )}
    </View>
  );
}

const ECHEANCES = [{ valeur: 0, texte: 'Aucune' }, { valeur: 3, texte: '3 jours' }, { valeur: 7, texte: '1 semaine' }, { valeur: 14, texte: '2 semaines' }, { valeur: 30, texte: '1 mois' }];
const PRIORITES = ['Basse', 'Normale', 'Haute'].map((v) => ({ valeur: v, texte: v }));

/** Formulaire d'ajout d'une tâche (chef du projet) : titre, responsable, phase, échéance, priorité. Gardée pour plus tard sans réseau. */
function NouvelleTache({ projet, onFermer, onTermine }: { projet: Projet; onFermer: () => void; onTermine: (m: string) => void }) {
  const [titre, setTitre] = useState('');
  const [responsable, setResponsable] = useState<number | null>(null);
  const [phase, setPhase] = useState<number | null>(null);
  const [delai, setDelai] = useState(7);
  const [priorite, setPriorite] = useState('Normale');
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);

  async function enregistrer() {
    if (!titre.trim()) { setErreur('Indiquez le titre de la tâche.'); return; }
    setCharge(true); setErreur(null);
    try {
      const corps: Record<string, string | number> = { titre: titre.trim(), priorite };
      if (responsable) corps.responsable_id = responsable;
      if (phase) corps.phase_id = phase;
      if (delai) corps.echeance = dansJours(delai);
      const r = await envoyerOuDifferer(`/projets/${projet.id}/taches`, corps, `Tâche : ${titre.trim()}`);
      onTermine(r.differe ? 'Pas de réseau : la tâche sera créée à la prochaine connexion.' : 'Tâche ajoutée.');
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
    finally { setCharge(false); }
  }

  return (
    <View style={{ marginVertical: 10 }}>
      <Message texte={erreur} />
      <Champ libelle="Titre" placeholder="Ex. : tirage des câbles au 2e étage" value={titre} onChangeText={setTitre} autoFocus />
      <Choix libelle="Confier à" mode="feuille" valeur={responsable} onChange={setResponsable}
        options={[{ valeur: null, texte: 'Personne pour l’instant' }, ...(projet.equipe ?? []).map((u) => ({ valeur: u.id, texte: u.nom }))]} />
      {projet.phases && projet.phases.length > 0 && <Choix libelle="Phase" valeur={phase} onChange={setPhase}
        options={[{ valeur: null, texte: 'Aucune' }, ...projet.phases.map((ph) => ({ valeur: ph.id, texte: ph.nom }))]} />}
      <Choix libelle="À terminer dans" valeur={delai} onChange={setDelai} options={ECHEANCES} />
      <Choix libelle="Priorité" valeur={priorite} onChange={setPriorite} options={PRIORITES} />
      <Bouton titre="Enregistrer la tâche" icone="check" onPress={enregistrer} charge={charge} />
      <View style={{ marginTop: 8 }}><Bouton titre="Annuler" variante="clair" onPress={onFermer} /></View>
    </View>
  );
}
