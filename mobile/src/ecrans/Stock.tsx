// Stock : quantités disponibles, et sorties vers un chantier même sans réseau
import React, { useState } from 'react';
import { View } from 'react-native';
import { api, envoyerOuDifferer, fmt, jour, lireNombre } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, BarreRecherche, Onglets, Bouton, C, Carte, Champ, Chargement, Choix, Message, Note, P, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { ListeStock as ListeStockApi , ArticleDetail } from '../types';

/** Quantité lisible : « 12 », « 3,5 ». */
const qte = (n: number | string) => String(Math.round(Number(n) * 1000) / 1000).replace('.', ',');

const VUES = [{ cle: '', libelle: 'Tous' }, { cle: 'alerte', libelle: 'Sous le seuil' }, { cle: 'rupture', libelle: 'En rupture' }];

/** Articles en stock avec recherche et onglets (tous, sous le seuil, en rupture). */
export function ListeStock({ aller, version }: { aller: Aller; version: number }) {
  const [vue, setVue] = useState('');
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge, recharger } = useDonnees<ListeStockApi>(() => api.get(`/stock?vue=${vue}&q=${encodeURIComponent(recherche)}`), [vue, recherche, version]);
  return (
    <Liste donnees={donnees?.articles} charge={charge} recharger={recharger} vide="Aucun article."
      entete={<>
        <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Article, référence, emplacement" libelle="Rechercher un article" />
        <Onglets options={VUES.map((v) => ({ valeur: v.cle, texte: v.libelle }))} valeur={vue} onChange={setVue} />
        <Message texte={erreur} />
      </>}
      rendu={(a) => (
        <Carte onPress={() => aller({ nom: 'article', id: a.id })} accessibilityLabel={`${a.nom}, ${qte(a.quantite)} ${a.unite} en stock`}>
          <View style={s.ligne}>
            <View style={{ flex: 1 }}>
              <T style={s.gras} numberOfLines={2}>{a.nom}</T>
              <Note>{[a.reference, a.emplacement].filter(Boolean).join(' · ')}</Note>
            </View>
            <View style={{ alignItems: 'flex-end', gap: 4 }}>
              <T style={{ fontFamily: P.titre, fontSize: 18, color: a.rupture ? C.danger : C.texte }}>{qte(a.quantite)} <T style={{ fontSize: 13, color: C.texte2 }}>{a.unite}</T></T>
              {a.rupture ? <Badge ton="danger" texte="Rupture" /> : a.alerte ? <Badge ton="alerte" texte="Sous le seuil" /> : null}
            </View>
          </View>
          {donnees?.couts && <Note>Coût moyen {fmt(a.cmp)} USD · valeur {fmt(a.valeur)} USD</Note>}
        </Carte>
      )} />
  );
}

const TYPES: { cle: string; libelle: string }[] = [
  { cle: 'sortie', libelle: 'Sortie' }, { cle: 'retour', libelle: 'Retour' }, { cle: 'entree', libelle: 'Entrée' }, { cle: 'inventaire', libelle: 'Inventaire' },
];

/** Fiche article et mouvement depuis le chantier (même hors ligne). */
export function FicheArticle({ id, onMessage }: { id: number; onMessage: (m: string) => void }) {
  const { donnees: a, erreur, charge, recharger } = useDonnees<ArticleDetail>(() => api.get(`/stock/${id}`), [id]);
  const [type, setType] = useState('sortie');
  const [quantite, setQuantite] = useState('');
  const [prix, setPrix] = useState('');
  const [projet, setProjet] = useState<number | null>(null);
  const [bon, setBon] = useState('');
  const [motif, setMotif] = useState('');
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);

  async function enregistrer() {
    const lu = lireNombre(quantite, false);
    if (lu.erreur !== undefined) { setErreurAction(lu.erreur); return; }
    if (type === 'entree' && prix.trim() && lireNombre(prix).erreur) { setErreurAction(lireNombre(prix).erreur ?? null); return; }
    const n = lu.n;
    if (!(n >= 0) || quantite.trim() === '' || (type !== 'inventaire' && n <= 0)) { setErreurAction('Indiquez une quantité valable.'); return; }
    if (type === 'retour' && !projet) { setErreurAction('Indiquez le projet dont revient le matériel.'); return; }
    if (type === 'inventaire' && !motif.trim()) { setErreurAction("Indiquez la raison de l'écart d'inventaire."); return; }
    if (type === 'entree' && prix.trim() === '') { setErreurAction("Indiquez le prix d'achat unitaire."); return; }
    setOccupe(true); setErreurAction(null);
    try {
      const corps: Record<string, string | number> = { type, quantite: quantite.trim() };
      if (projet && (type === 'sortie' || type === 'retour')) corps.projet_id = projet;
      if (type === 'entree') corps.prix_unitaire = prix.trim();
      if (bon.trim()) corps.reference = bon.trim();
      if (motif.trim()) corps.motif = motif.trim();
      const r = await envoyerOuDifferer(`/stock/${id}/mouvements`, corps, `${TYPES.find((t) => t.cle === type)?.libelle} de stock : ${quantite} ${a?.unite ?? ''} · ${a?.nom ?? ''}`);
      onMessage(r.differe ? 'Pas de réseau : le mouvement sera envoyé à la prochaine connexion.' : r.donnees.message);
      setQuantite(''); setPrix(''); setBon(''); setMotif('');
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Mouvement impossible.'); }
    finally { setOccupe(false); }
  }

  if (!a) return charge ? <Chargement /> : <Message texte={erreur} />;
  const types = TYPES.filter((t) => t.cle !== 'entree' || a.couts);
  return (
    <View>
      <Carte style={{ backgroundColor: C.bleu, borderColor: C.bleu }}>
        <T style={{ color: C.menuTexte, fontSize: 13 }}>{a.reference} · {a.categorie}</T>
        <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 18, marginVertical: 4 }}>{a.nom}</T>
        <T style={[s.chiffre, { color: '#fff', fontSize: 30 }]}>{qte(a.quantite)} <T style={{ color: C.orSurBleu, fontSize: 15, fontFamily: P.texteGras }}>{a.unite}</T></T>
        <T style={{ color: C.menuTexte, fontSize: 13 }}>{Number(a.seuil) > 0 ? `Seuil d'alerte : ${qte(a.seuil)}` : "Pas de seuil d'alerte"}{a.emplacement ? ` · ${a.emplacement}` : ''}</T>
        {a.couts && <T style={{ color: C.menuTexte, fontSize: 13, marginTop: 4 }}>Coût moyen {fmt(a.cmp)} USD · valeur {fmt(a.valeur)} USD</T>}
        {(a.rupture || a.alerte) && <View style={{ marginTop: 8 }}><Badge ton={a.rupture ? 'danger' : 'alerte'} texte={a.rupture ? 'Rupture de stock' : 'Sous le seuil'} /></View>}
      </Carte>

      {a.modifiable && (
        <Carte>
          <Titre>Mouvement</Titre>
          <Choix libelle="Type" valeur={type} onChange={(v) => { setType(v); setErreurAction(null); }} options={types.map((t) => ({ valeur: t.cle, texte: t.libelle }))} />
          <Champ libelle={type === 'inventaire' ? 'Quantité comptée' : 'Quantité'} value={quantite} onChangeText={setQuantite} keyboardType="decimal-pad" placeholder={a.unite} />
          {type === 'entree' && <Champ libelle="Prix d'achat unitaire (USD)" placeholder="0,00" value={prix} onChangeText={setPrix} keyboardType="decimal-pad" />}
          {(type === 'sortie' || type === 'retour') && (
            <Choix libelle={type === 'retour' ? "Projet d'où revient le matériel" : 'Projet'} mode="feuille" valeur={projet} onChange={setProjet}
              options={[...(type === 'sortie' ? [{ valeur: null, texte: 'Aucun (usage interne)' }] : []), ...a.projets.map((p) => ({ valeur: p.id, texte: p.nom }))]} />
          )}
          {type !== 'inventaire' && <Champ libelle="N° de bon (facultatif)" placeholder="Ex. : BS-0125" value={bon} onChangeText={setBon} />}
          <Champ libelle={type === 'inventaire' ? "Raison de l'écart" : 'Motif (facultatif)'} placeholder={type === 'inventaire' ? 'Ex. : casse constatée, erreur de comptage' : 'Ex. : remplacement sous garantie'} value={motif} onChangeText={setMotif} />
          <Message texte={erreurAction} />
          <Bouton titre={`Enregistrer ${type === 'sortie' ? 'la sortie' : type === 'retour' ? 'le retour' : type === 'entree' ? "l'entrée" : "l'inventaire"}`} charge={occupe} onPress={enregistrer} />
        </Carte>
      )}

      <Carte>
        <Titre>Derniers mouvements</Titre>
        {a.mouvements.length === 0 && <Note>Aucun mouvement.</Note>}
        {a.mouvements.map((m, i) => (
          <View key={i} style={{ paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
            <View style={s.ligne}>
              <T style={{ fontFamily: P.texteMoyen }}>{m.libelle}</T>
              <T style={{ fontFamily: P.texteGras, color: Number(m.quantite) >= 0 ? C.ok : C.danger, fontVariant: ['tabular-nums'] }}>{Number(m.quantite) > 0 ? '+' : Number(m.quantite) < 0 ? '−' : ''}{qte(Math.abs(Number(m.quantite)))}</T>
            </View>
            <Note>{[jour(m.date), m.projet && `Projet : ${m.projet}`, m.reference && `Bon ${m.reference}`, m.motif, m.par].filter(Boolean).join(' · ')} · stock {qte(m.stock_apres)}{a.couts && m.valeur !== undefined ? ` · ${fmt(m.valeur)} $` : ''}</Note>
          </View>
        ))}
      </Carte>
    </View>
  );
}
