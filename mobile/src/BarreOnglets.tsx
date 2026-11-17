// Barre d'onglets flottante : pastille dorée qui glisse vers l'onglet actif, icône qui rebondit au toucher
import React, { useEffect, useRef, useState } from 'react';
import { Animated, Easing, Platform, Pressable, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { C, Icone, NomIcone, P, T, vibrer } from './ui';

const PASTILLE_L = 54;
const PASTILLE_H = 32;
const natif = Platform.OS !== 'web';
// Sur le web, pas de contour carré au clic ni au survol
const sansContour = Platform.OS === 'web' ? ({ outlineStyle: 'none', cursor: 'pointer' } as any) : null;

/** Barre flottante : la pastille glisse vers l'onglet actif, l'icône rebondit au toucher. */
export default function BarreOnglets<O extends string>({ onglets, actif, icones, libelles, onChoisir }: {
  onglets: O[]; actif: O; icones: Record<O, NomIcone>; libelles: Record<O, string>; onChoisir: (o: O) => void;
}) {
  const bas = useSafeAreaInsets().bottom;
  const [largeur, setLargeur] = useState(0);
  const index = Math.max(0, onglets.indexOf(actif));
  const position = useRef(new Animated.Value(index)).current;
  const rebonds = useRef<Record<string, Animated.Value>>({}).current;
  onglets.forEach((o) => { rebonds[o] ??= new Animated.Value(1); });

  useEffect(() => {
    Animated.spring(position, { toValue: index, friction: 8, tension: 90, useNativeDriver: natif }).start();
  }, [index]);

  const toucher = (o: O) => {
    if (o !== actif) vibrer();
    const v = rebonds[o];
    v.setValue(0.78);
    Animated.spring(v, { toValue: 1, friction: 4, tension: 160, useNativeDriver: natif }).start();
    onChoisir(o);
  };

  const pas = largeur / Math.max(onglets.length, 1);
  return (
    <View style={[styles.zone, { paddingBottom: Math.max(bas, 10) }]}>
      <View accessibilityRole="tablist" style={styles.barre} onLayout={(e) => setLargeur(e.nativeEvent.layout.width)}>
        {largeur > 0 && (
          <Animated.View pointerEvents="none" style={[styles.pastille, {
            transform: [{ translateX: position.interpolate({ inputRange: onglets.map((_, i) => i), outputRange: onglets.map((_, i) => i * pas + (pas - PASTILLE_L) / 2), extrapolate: 'clamp' }) }],
          }]} />
        )}
        {onglets.map((o) => {
          const estActif = o === actif;
          return (
            <Pressable key={o} onPress={() => toucher(o)} accessibilityRole="tab" accessibilityState={{ selected: estActif }} accessibilityLabel={libelles[o]}
              style={[styles.onglet, sansContour]}>
              <Animated.View style={[styles.icone, { transform: [{ scale: rebonds[o] }] }]}>
                <Icone nom={icones[o]} taille={20} couleur={estActif ? C.bleu : C.texte2} />
              </Animated.View>
              <T numberOfLines={1} style={[styles.libelle, estActif ? styles.libelleActif : null]}>{libelles[o]}</T>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  zone: { backgroundColor: C.fond, paddingHorizontal: 12, paddingTop: 6 },
  barre: {
    // Couleurs d'origine (blanc, pastille pêche) ; l'ombre détache la barre du fond gris clair
    flexDirection: 'row', backgroundColor: '#FFFFFF', borderRadius: 26, paddingTop: 8, paddingBottom: 7,
    borderWidth: 1, borderColor: 'rgba(11,31,58,0.06)',
    shadowColor: '#0B1F3A', shadowOpacity: 0.16, shadowRadius: 18, shadowOffset: { width: 0, height: 6 }, elevation: 12,
  },
  pastille: { position: 'absolute', top: 8, left: 0, width: PASTILLE_L, height: PASTILLE_H, borderRadius: PASTILLE_H / 2, backgroundColor: '#FFE6C4' },
  onglet: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 4, minHeight: 52 },
  icone: { width: PASTILLE_L, height: PASTILLE_H, alignItems: 'center', justifyContent: 'center' },
  libelle: { fontSize: 11, fontFamily: P.texte, color: C.texte2 },
  libelleActif: { color: C.bleu, fontFamily: P.texteGras },
});
