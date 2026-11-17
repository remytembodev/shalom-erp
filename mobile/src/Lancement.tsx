// Animation d'ouverture : le bouclier (identique à l'écran natif), les trois chevrons qui montent, le nom, puis l'application.
import React, { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Platform, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { C, P } from './ui';

const TAILLE = 160; // même taille que l'image de l'écran de démarrage natif (app.json : imageWidth)
const BOUCLIER = 'M50 5 L86 16.5 V45 C86 69 71.5 85.5 50 95 C28.5 85.5 14 69 14 45 V16.5 Z';
const LONGUEUR_BOUCLIER = 260;
const CHEVRONS = [
  { d: 'M31 70 L50 55 L69 70', couleur: '#FFFFFF', opacite: 0.35 },
  { d: 'M31 57 L50 42 L69 57', couleur: '#FFFFFF', opacite: 0.7 },
  { d: 'M31 44 L50 29 L69 44', couleur: C.or, opacite: 1 },
];
const DUREE_MINIMALE = 1900;

const CheminAnime = Animated.createAnimatedComponent(Path);
const natif = Platform.OS !== 'web';

/**
 * Reste affichée au moins le temps de l'animation, et tant que `pret` est faux ; puis s'efface en révélant l'application.
 * `polices` : le nom n'apparaît qu'une fois la police de la charte chargée.
 */
export default function Lancement({ pret, polices, onFini }: { pret: boolean; polices: boolean; onFini: () => void }) {
  const trace = useRef(new Animated.Value(natif ? 0 : LONGUEUR_BOUCLIER)).current; // sur mobile, le bouclier est déjà affiché par l'écran natif
  const chevrons = useRef(CHEVRONS.map(() => new Animated.Value(0))).current;
  const halo = useRef(new Animated.Value(0)).current;
  const nom = useRef(new Animated.Value(0)).current;
  const barre = useRef(new Animated.Value(0)).current;
  const sortie = useRef(new Animated.Value(0)).current;
  const [animationFinie, setAnimationFinie] = useState(false);
  const [mouvementReduit, setMouvementReduit] = useState(false);
  const debut = useRef(Date.now()).current;

  // Entrée
  useEffect(() => {
    let annule = false;
    AccessibilityInfo.isReduceMotionEnabled().catch(() => false).then((reduit) => {
      if (annule) return;
      if (reduit) {
        setMouvementReduit(true);
        trace.setValue(0); chevrons.forEach((c) => c.setValue(1)); nom.setValue(1);
        setAnimationFinie(true);
        return;
      }
      Animated.sequence([
        Animated.timing(trace, { toValue: 0, duration: natif ? 0 : 700, easing: Easing.inOut(Easing.cubic), useNativeDriver: false }),
        Animated.stagger(170, chevrons.map((c) => Animated.spring(c, { toValue: 1, friction: 7, tension: 70, useNativeDriver: natif }))),
        Animated.timing(halo, { toValue: 1, duration: 900, easing: Easing.out(Easing.cubic), useNativeDriver: natif }),
      ]).start(() => !annule && setAnimationFinie(true));
      // Barre de chargement indéterminée
      Animated.loop(Animated.timing(barre, { toValue: 1, duration: 1100, easing: Easing.inOut(Easing.quad), useNativeDriver: natif })).start();
    });
    return () => { annule = true; };
  }, []);

  // Le nom, dès que la police est prête
  useEffect(() => {
    if (polices && !mouvementReduit) Animated.timing(nom, { toValue: 1, duration: 600, delay: natif ? 700 : 1250, easing: Easing.out(Easing.cubic), useNativeDriver: natif }).start();
  }, [polices, mouvementReduit]);

  // Sortie : quand l'animation est jouée et l'application prête
  useEffect(() => {
    if (!animationFinie || !pret || !polices) return;
    const attente = Math.max(0, DUREE_MINIMALE - (Date.now() - debut));
    const t = setTimeout(() => {
      Animated.timing(sortie, { toValue: 1, duration: mouvementReduit ? 200 : 420, easing: Easing.in(Easing.cubic), useNativeDriver: natif }).start(() => onFini());
    }, mouvementReduit ? 0 : attente);
    return () => clearTimeout(t);
  }, [animationFinie, pret, polices]);

  const echelleSortie = sortie.interpolate({ inputRange: [0, 1], outputRange: [1, 1.12] });
  const opaciteFond = sortie.interpolate({ inputRange: [0, 0.6, 1], outputRange: [1, 1, 0] });
  const opaciteContenu = sortie.interpolate({ inputRange: [0, 0.5], outputRange: [1, 0], extrapolate: 'clamp' });

  return (
    <Animated.View pointerEvents="none" style={[StyleSheet.absoluteFill, styles.fond, { opacity: opaciteFond }]}
      accessible accessibilityRole="progressbar" accessibilityLabel="Ekenge Pilote, chargement">
      {/* Deux ondes dorées qui partent du bouclier une fois les chevrons en place */}
      {[0, 1].map((k) => (
        <Animated.View key={k} style={[styles.centre, styles.onde, {
          opacity: Animated.multiply(halo.interpolate({ inputRange: [0, 0.15 + k * 0.2, 1], outputRange: [0, 0.85 - k * 0.3, 0] }), opaciteContenu),
          transform: [{ scale: halo.interpolate({ inputRange: [0, 1], outputRange: [0.75, 1.75 + k * 0.45] }) }],
        }]} />
      ))}
      <Animated.View style={[styles.centre, { opacity: opaciteContenu, transform: [{ scale: echelleSortie }] }]}>
        <Svg width={TAILLE} height={TAILLE} viewBox="0 0 100 100">
          <CheminAnime d={BOUCLIER} fill={C.bleu} stroke={C.or} strokeWidth={5} strokeLinejoin="round"
            strokeDasharray={`${LONGUEUR_BOUCLIER}`} strokeDashoffset={trace} />
        </Svg>
        {CHEVRONS.map((ch, i) => (
          <Animated.View key={i} style={[StyleSheet.absoluteFill, {
            opacity: chevrons[i].interpolate({ inputRange: [0, 0.5, 1], outputRange: [0, 1, 1], extrapolate: 'clamp' }),
            transform: [{ translateY: chevrons[i].interpolate({ inputRange: [0, 1], outputRange: [22, 0] }) }, { scale: chevrons[i].interpolate({ inputRange: [0, 1], outputRange: [0.85, 1] }) }],
          }]}>
            <Svg width={TAILLE} height={TAILLE} viewBox="0 0 100 100">
              <Path d={ch.d} fill="none" stroke={ch.couleur} strokeOpacity={ch.opacite} strokeWidth={7.5} strokeLinecap="round" strokeLinejoin="round" />
            </Svg>
          </Animated.View>
        ))}
      </Animated.View>

      {/* Nom et chargement, sous le bouclier sans le déplacer */}
      <Animated.View style={[styles.bas, { opacity: Animated.multiply(nom, opaciteContenu), transform: [{ translateY: nom.interpolate({ inputRange: [0, 1], outputRange: [14, 0] }) }] }]}>
        {polices && (
          <>
            <Text style={styles.marque}>EKENGE</Text>
            <Text style={styles.pilote}>PILOTE</Text>
          </>
        )}
        {!mouvementReduit && (
          <View style={styles.piste}>
            <Animated.View style={[styles.indicateur, { transform: [{ translateX: barre.interpolate({ inputRange: [0, 1], outputRange: [-48, 120] }) }] }]} />
          </View>
        )}
      </Animated.View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  fond: { backgroundColor: C.bleu, zIndex: 100 },
  centre: { position: 'absolute', top: '50%', left: '50%', width: TAILLE, height: TAILLE, marginTop: -TAILLE / 2, marginLeft: -TAILLE / 2 },
  onde: { borderRadius: TAILLE, borderWidth: 2, borderColor: C.or },
  bas: { position: 'absolute', top: '50%', left: 0, right: 0, marginTop: TAILLE / 2 + 28, alignItems: 'center' },
  marque: { color: '#FFFFFF', fontFamily: P.titreFort, fontSize: 26, letterSpacing: 6, paddingLeft: 6 },
  pilote: { color: C.or, fontFamily: P.titre, fontSize: 13, letterSpacing: 9.5, paddingLeft: 9.5, marginTop: 2 },
  piste: { width: 120, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.12)', overflow: 'hidden', marginTop: 26 },
  indicateur: { width: 48, height: 3, borderRadius: 2, backgroundColor: C.or },
});
