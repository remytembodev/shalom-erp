// Mise en page commune aux écrans : contexte de défilement, page défilante et liste optimisée (FlatList).
// Chaque écran défile seul : une liste longue ne monte que les lignes visibles, au lieu de tout dessiner dans une page.
import React, { createContext, useContext, useState } from 'react';
import { FlatList, Platform, RefreshControl, ScrollViewProps } from 'react-native';
import { KeyboardAwareScrollView } from 'react-native-keyboard-controller';
import { C, Chargement, Note, s } from './ui';

/** Ce que l'écran hôte prête à son contenu : rafraîchissement global, marge basse (bouton flottant), verrou de défilement. */
export type Cadre = { rafraichir?: () => Promise<void>; bas?: number; defilable: boolean };
export const CadreDefilement = createContext<Cadre>({ defilable: true });

function useRafraichissement(local?: () => Promise<unknown>) {
  const cadre = useContext(CadreDefilement);
  const [rafraichit, setRafraichit] = useState(false);
  const action = cadre.rafraichir ?? local;
  const controle = action
    ? <RefreshControl refreshing={rafraichit} tintColor={C.bleu} colors={[C.or]}
        onRefresh={async () => { setRafraichit(true); try { await action(); } finally { setRafraichit(false); } }} />
    : undefined;
  return { cadre, controle };
}

/**
 * Marge entre le champ saisi et le haut du clavier. Sur Android, l'application occupe tout l'écran
 * (sous les barres système) : le système ne rétrécit plus la fenêtre quand le clavier sort, c'est donc
 * la zone défilante qui fait remonter le champ actif pour qu'il reste visible.
 */
const ESPACE_CLAVIER = 24;
const defilementClavier = (props: ScrollViewProps) => <KeyboardAwareScrollView {...props} bottomOffset={ESPACE_CLAVIER} />;

/** Page défilante (fiches, formulaires) ; tirer vers le bas recharge quand l'hôte le permet. */
export function Page({ children }: { children: React.ReactNode }) {
  const { cadre, controle } = useRafraichissement();
  return (
    <KeyboardAwareScrollView scrollEnabled={cadre.defilable} keyboardShouldPersistTaps="handled" refreshControl={controle} bottomOffset={ESPACE_CLAVIER}
      contentContainerStyle={[s.page, !!cadre.bas && { paddingBottom: cadre.bas }]}>
      {children}
    </KeyboardAwareScrollView>
  );
}

/**
 * Liste optimisée : seules les lignes visibles sont dessinées. L'en-tête (recherche, filtres, message d'erreur)
 * défile avec la liste ; tirer vers le bas recharge (tout l'écran sur un onglet, la liste seule ailleurs).
 */
export function Liste<T>({ donnees, rendu, cle, entete, vide, charge, recharger, pied }: {
  donnees: T[] | null | undefined; rendu: (x: T, i: number) => React.ReactElement | null; cle?: (x: T, i: number) => string | number;
  entete?: React.ReactNode; vide?: React.ReactNode; charge?: boolean; recharger?: () => Promise<unknown>; pied?: React.ReactNode;
}) {
  const { cadre, controle } = useRafraichissement(recharger);
  return (
    <FlatList
      data={donnees ?? []}
      renderItem={({ item, index }) => rendu(item, index)}
      keyExtractor={(x, i) => String(cle ? cle(x, i) : ((x as { id?: number }).id ?? i))}
      // Les lignes dépendent souvent de l'état de l'écran (action en cours, formulaire ouvert) : les redessiner avec lui
      extraData={rendu}
      ListHeaderComponent={<>{entete}{charge && !donnees && <Chargement />}</>}
      ListEmptyComponent={donnees ? (typeof vide === 'string' ? <Note>{vide}</Note> : <>{vide}</>) : undefined}
      ListFooterComponent={pied ? <>{pied}</> : undefined}
      contentContainerStyle={[s.page, !!cadre.bas && { paddingBottom: cadre.bas }]}
      keyboardShouldPersistTaps="handled" scrollEnabled={cadre.defilable} refreshControl={controle}
      // Un champ dans la liste (recherche, saisie rapide) remonte lui aussi au-dessus du clavier
      renderScrollComponent={defilementClavier}
      initialNumToRender={10} maxToRenderPerBatch={10} windowSize={9} removeClippedSubviews={Platform.OS === 'android'}
    />
  );
}
