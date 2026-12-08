// Programme de prospection : la semaine jour par jour, et les gestes du terrain (fait avec compte rendu, reporter, ajouter).
import React, { useState } from 'react';
import { Pressable, View } from 'react-native';
import { api, aujourdhui, envoyerOuDifferer, pluriel } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Barre, Bouton, C, Carte, Champ, ChampDate, Chargement, Choix, Icone, Message, Note, P, T, Titre, s } from '../ui';
import { ActionProspection, SemaineProspection, TiersResume } from '../types';

/** Date AAAA-MM-JJ décalée de n jours (calcul en UTC : pas de surprise au changement d'heure). */
function decaler(date: string, n: number): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

const HEURE = /^([01]\d|2[0-3]):[0-5]\d$/;

type Geste = { id: number; mode: 'faite' | 'reporter' };

export function Programme({ aller, version, onMessage }: { aller: Aller; version: number; onMessage: (m: string) => void }) {
  const [semaine, setSemaine] = useState(aujourdhui());
  const [commercial, setCommercial] = useState<number | null>(null);
  const { donnees: d, erreur, charge, recharger } = useDonnees<SemaineProspection>(
    () => api.get(`/prospection?semaine=${semaine}${commercial ? `&commercial=${commercial}` : ''}`), [semaine, commercial, version]);
  const [geste, setGeste] = useState<Geste | null>(null);
  const [texte, setTexte] = useState('');
  const [dateReport, setDateReport] = useState('');
  const [ajout, setAjout] = useState<string | null>(null);
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function agir(cle: string, action: () => Promise<{ differe: boolean }>, ok: string) {
    setOccupe(cle); setErreurAction(null);
    try {
      const r = await action();
      onMessage(r.differe ? 'Pas de réseau : la saisie sera envoyée à la prochaine connexion.' : ok);
      setGeste(null); setTexte(''); setAjout(null);
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  const ouvrir = (g: Geste, a: ActionProspection) => { setGeste(g); setTexte(''); setErreurAction(null); setDateReport(a.date < aujourdhui() ? aujourdhui() : decaler(a.date, 1)); };

  /** Une action du programme, avec ses gestes (fait, reporter, annuler) quand on peut la gérer. */
  const ligne = (a: ActionProspection, i: number, avecDate = false) => {
    const ouvert = geste?.id === a.id ? geste.mode : null;
    const ton = a.statut === 'Faite' ? 'ok' : a.statut === 'Annulée' ? 'neutre' : a.en_retard ? 'danger' : 'marque';
    return (
      <View key={a.id} style={{ paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
        <View style={{ flexDirection: 'row', gap: 10 }}>
          <T style={{ width: 48, fontVariant: ['tabular-nums'], color: C.texte2, fontWeight: '600' }}>{avecDate ? `${a.date.slice(8, 10)}/${a.date.slice(5, 7)}` : a.heure ?? ''}</T>
          <View style={{ flex: 1, opacity: a.statut === 'Annulée' ? 0.55 : 1 }}>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' }}>
              <Badge ton={ton} texte={a.en_retard ? 'En retard' : a.statut} />
              <T style={[s.gras, a.statut === 'Annulée' && { textDecorationLine: 'line-through' }]}>{a.type}</T>
            </View>
            {a.tiers_id ? (
              <Pressable onPress={() => aller({ nom: 'prospect', id: a.tiers_id! })} accessibilityRole="link" accessibilityLabel={`Ouvrir la fiche ${a.cible}`} hitSlop={6}>
                <T style={{ color: C.bleu, textDecorationLine: 'underline', marginTop: 2 }}>{a.cible}</T>
              </Pressable>
            ) : !!a.cible && <T style={{ marginTop: 2 }}>{a.cible}</T>}
            {!!a.objectif && <Note>{a.objectif}</Note>}
            {a.reports > 0 && <Note>Reportée {a.reports} fois</Note>}
            {a.statut === 'Faite' && !!a.compte_rendu && <Note>Compte rendu : {a.compte_rendu}</Note>}
          </View>
        </View>
        {d?.modifiable && a.statut === 'Prévue' && !ouvert && (
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8, marginLeft: 58 }}>
            {a.date <= aujourdhui() && <Bouton titre="Fait" variante="clair" icone="check" onPress={() => ouvrir({ id: a.id, mode: 'faite' }, a)} />}
            <Bouton titre="Reporter" variante="tertiaire" onPress={() => ouvrir({ id: a.id, mode: 'reporter' }, a)} />
            <Bouton titre="Annuler" variante="tertiaire" charge={occupe === `x${a.id}`}
              onPress={() => agir(`x${a.id}`, () => envoyerOuDifferer(`/prospection/actions/${a.id}/annuler`, {}, `Action annulée : ${a.type}`), 'Action annulée.')} />
          </View>
        )}
        {ouvert === 'faite' && (
          <View style={{ marginTop: 10 }}>
            <Champ libelle="Compte rendu" value={texte} onChangeText={setTexte} multiline placeholder="Qui avez-vous vu, ce qui a été dit, la suite…" autoFocus />
            {!!a.tiers_id && <Note>Le compte rendu sera aussi noté sur la fiche du prospect.</Note>}
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 8 }}>
              <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setGeste(null)} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Valider" desactive={!texte.trim()} charge={occupe === `f${a.id}`}
                onPress={() => agir(`f${a.id}`, () => envoyerOuDifferer(`/prospection/actions/${a.id}/faite`, { compte_rendu: texte.trim() }, `Compte rendu : ${a.type} ${a.cible}`), 'Action faite.')} /></View>
            </View>
          </View>
        )}
        {ouvert === 'reporter' && (
          <View style={{ marginTop: 10 }}>
            <ChampDate libelle="Nouvelle date" valeur={dateReport} onChange={setDateReport} min={aujourdhui()} />
            <Champ libelle="Heure (facultatif)" value={texte} onChangeText={setTexte} placeholder={a.heure ?? '09:30'} keyboardType="numbers-and-punctuation" maxLength={5} />
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => setGeste(null)} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Reporter" desactive={!!texte && !HEURE.test(texte)} charge={occupe === `r${a.id}`}
                onPress={() => agir(`r${a.id}`, () => envoyerOuDifferer(`/prospection/actions/${a.id}/reporter`, { date: dateReport, heure: texte || null }, `Report : ${a.type} ${a.cible}`), 'Action reportée.')} /></View>
            </View>
          </View>
        )}
      </View>
    );
  };

  if (!d) return charge ? <Chargement /> : <Message texte={erreur} />;
  const b = d.bilan;
  const cetteSemaine = aujourdhui() >= d.debut && aujourdhui() <= d.fin;
  const jours = d.jours.filter((j, i) => j.actions.length || j.relances.length || (!j.passe && (i < 5 || ajout === j.date)));
  return (
    <View>
      <View style={[s.ligne, { marginBottom: 12 }]}>
        <BoutonRond icone="chevron-left" libelle="Semaine précédente" onPress={() => setSemaine(decaler(d.debut, -7))} />
        <Pressable onPress={() => setSemaine(aujourdhui())} accessibilityRole="button" accessibilityLabel="Revenir à cette semaine" style={{ flex: 1, alignItems: 'center' }}>
          <T style={{ fontFamily: P.titre, fontSize: 17 }}>{d.titre}</T>
          <Note>{cetteSemaine ? 'Cette semaine' : 'Toucher pour revenir à cette semaine'}</Note>
        </Pressable>
        <BoutonRond icone="chevron-right" libelle="Semaine suivante" onPress={() => setSemaine(decaler(d.debut, 7))} />
      </View>
      {d.commerciaux.length > 1 && (
        <Choix libelle="Commercial" mode="feuille" valeur={d.commercial.id} onChange={(v) => setCommercial(v)}
          options={d.commerciaux.map((c) => ({ valeur: c.id, texte: c.name }))} />
      )}
      <Message texte={erreur} />
      <Message texte={erreurAction} />

      <Carte>
        <Titre>Objectifs de {d.mois}</Titre>
        {([['Visites et rendez-vous', b.visites], ['Appels et relances', b.appels], ['Nouveaux prospects', b.prospects]] as const).map(([libelle, o]) => (
          <View key={libelle} style={{ marginTop: 8 }}>
            <View style={s.ligne}><T style={{ flex: 1 }}>{libelle}</T><T style={[s.gras, { fontVariant: ['tabular-nums'] }]}>{o.fait}{o.objectif ? ` / ${o.objectif}` : ''}</T></View>
            {o.objectif > 0 && <Barre pct={(o.fait * 100) / o.objectif} />}
          </View>
        ))}
        <Note>{b.actions.faites} sur {pluriel(b.actions.prevues, 'action(s) prévue(s)')} ce mois-ci{b.actions.en_retard ? ` · ${b.actions.en_retard} en retard` : ''}.</Note>
        {!!d.orientations && <View style={{ marginTop: 8 }}><T style={s.gras}>Orientations</T><T>{d.orientations}</T></View>}
      </Carte>

      {d.retard.length > 0 && (
        <Carte style={{ borderColor: C.danger }}>
          <Titre>En retard</Titre>
          <Note>À marquer faites avec un compte rendu, ou à reporter.</Note>
          {d.retard.map((a, i) => ligne(a, i, true))}
        </Carte>
      )}

      {d.modifiable && !ajout && <View style={{ marginBottom: 12 }}><Bouton titre="Ajouter une action" icone="plus" onPress={() => setAjout(cetteSemaine ? aujourdhui() : d.debut < aujourdhui() ? aujourdhui() : d.debut)} /></View>}
      {d.modifiable && ajout && <NouvelleAction key={ajout} date={ajout} types={d.types} repetitions={d.repetitions} commercial={d.commercial.id} occupe={occupe === 'ajout'}
        onAnnuler={() => setAjout(null)}
        onValider={(corps, libelle) => agir('ajout', () => envoyerOuDifferer('/prospection/actions', corps, libelle), 'Action ajoutée au programme.')} />}

      {jours.length === 0 && <Carte><Note>Rien n'était prévu cette semaine.</Note></Carte>}
      {jours.map((j) => (
        <Carte key={j.date} style={j.aujourdhui ? { borderColor: C.marque, borderWidth: 2 } : undefined}>
          <View style={s.ligne}>
            <View style={{ flex: 1 }}><Titre>{j.libelle}{j.aujourdhui ? " — aujourd'hui" : j.date === decaler(aujourdhui(), 1) ? ' — demain' : ''}</Titre></View>
            {d.modifiable && !j.passe && (
              <Pressable onPress={() => setAjout(j.date)} accessibilityRole="button" accessibilityLabel={`Ajouter une action le ${j.libelle}`} hitSlop={8}
                style={({ pressed }) => [{ width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: C.trait }, pressed && { opacity: 0.6 }]}>
                <Icone nom="plus" couleur={C.bleu} />
              </Pressable>
            )}
          </View>
          {j.actions.length === 0 && j.relances.length === 0 && <Note>Rien de prévu pour l'instant.</Note>}
          {j.actions.map((a, i) => ligne(a, i))}
          {j.relances.map((r, i) => (
            <Pressable key={`r${r.id}`} onPress={() => aller({ nom: 'prospect', id: r.tiers_id })} accessibilityRole="button" accessibilityLabel={`Relance ${r.tiers ?? ''} : ${r.libelle}`}
              style={{ flexDirection: 'row', gap: 10, paddingVertical: 10, borderTopWidth: i || j.actions.length ? 1 : 0, borderTopColor: C.traitFin }}>
              <View style={{ width: 48 }} />
              <View style={{ flex: 1 }}><View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><Badge ton="alerte" texte="Relance" /><T style={s.gras}>{r.tiers}</T></View><Note>{r.libelle}</Note></View>
            </Pressable>
          ))}
        </Carte>
      ))}
    </View>
  );
}

/** Formulaire d'ajout : type, heure, prospect enregistré ou cible libre, objectif, répétition. */
function NouvelleAction({ date: dateInitiale, types, repetitions, commercial, occupe, onAnnuler, onValider }: {
  date: string; types: string[]; repetitions: { valeur: string; libelle: string }[]; commercial: number; occupe: boolean;
  onAnnuler: () => void; onValider: (corps: object, libelle: string) => void;
}) {
  const [date, setDate] = useState(dateInitiale);
  const [type, setType] = useState(types[0] ?? 'Visite');
  const [heure, setHeure] = useState('');
  const [tiers, setTiers] = useState<number | null>(null);
  const [cible, setCible] = useState('');
  const [objectif, setObjectif] = useState('');
  const [repeter, setRepeter] = useState('non');
  const { donnees: prospects } = useDonnees<TiersResume[]>(() => api.get('/prospects'), []);
  const nom = prospects?.find((p) => p.id === tiers)?.nom;
  const pret = (tiers || cible.trim()) && (!heure || HEURE.test(heure));
  return (
    <Carte style={{ borderColor: C.bleu }}>
      <Titre>Nouvelle action</Titre>
      <ChampDate libelle="Date" valeur={date} onChange={setDate} min={aujourdhui()} />
      <Choix libelle="Type" valeur={type} onChange={setType} options={types.map((t) => ({ valeur: t, texte: t }))} mode="pastilles" />
      <Champ libelle="Heure (facultatif)" value={heure} onChangeText={setHeure} placeholder="09:30" keyboardType="numbers-and-punctuation" maxLength={5} />
      <Choix libelle="Prospect enregistré" mode="feuille" valeur={tiers} onChange={setTiers}
        options={[{ valeur: null, texte: 'Aucun — cible libre ci-dessous' }, ...(prospects ?? []).map((p) => ({ valeur: p.id, texte: p.nom }))]} />
      {!tiers && <Champ libelle="Cible" value={cible} onChangeText={setCible} placeholder="Ex. : hôtels du boulevard, Société X" />}
      <Champ libelle="Objectif (facultatif)" value={objectif} onChangeText={setObjectif} placeholder="Ex. : obtenir un rendez-vous technique" />
      <Choix libelle="Répéter" mode="feuille" valeur={repeter} onChange={setRepeter} options={repetitions.map((r) => ({ valeur: r.valeur, texte: r.libelle }))} />
      {!!heure && !HEURE.test(heure) && <Message ton="alerte" texte="Heure au format 09:30." />}
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={onAnnuler} /></View>
        <View style={{ flex: 1 }}><Bouton titre="Ajouter" desactive={!pret} charge={occupe}
          onPress={() => onValider({ commercial, date, type, heure: heure || null, tiers_id: tiers, cible: tiers ? null : cible.trim(), objectif: objectif.trim() || null, repeter },
            `Programme : ${type} ${nom ?? cible.trim()}`)} /></View>
      </View>
    </Carte>
  );
}

function BoutonRond({ icone, libelle, onPress }: { icone: 'chevron-left' | 'chevron-right'; libelle: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={libelle} hitSlop={6}
      style={({ pressed }) => [{ width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: C.trait }, pressed && { opacity: 0.6 }]}>
      <Icone nom={icone} couleur={C.bleu} />
    </Pressable>
  );
}
