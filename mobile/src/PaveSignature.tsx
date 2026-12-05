// Pavé de signature au doigt : les traits sont relevés en coordonnées 0 à 1 et envoyés tels quels au serveur,
// qui redessine lui-même l'image du bon d'intervention (aucune image fournie par le téléphone).
import React, { createContext, useContext, useMemo, useRef, useState } from 'react';
import { LayoutChangeEvent, PanResponder, Pressable, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { C, P, T } from './ui';

export type Traits = [number, number][][];

/** Fourni par l'écran qui défile : coupe le défilement le temps d'un trait (sinon, sur Android, la page bouge sous le doigt). */
export const VerrouDefilement = createContext<(defilable: boolean) => void>(() => {});

export default function PaveSignature({ onChange }: { onChange: (t: Traits) => void }) {
  const taille = useRef({ l: 1, h: 1 });
  const traits = useRef<Traits>([]);
  const verrou = useRef(useContext(VerrouDefilement));
  const [, rafraichir] = useState(0);
  const point = (x: number, y: number): [number, number] =>
    [Math.min(1, Math.max(0, x / taille.current.l)), Math.min(1, Math.max(0, y / taille.current.h))];

  const geste = useMemo(() => PanResponder.create({
    onStartShouldSetPanResponder: () => true,
    onMoveShouldSetPanResponder: () => true,
    // Le défilement de l'écran ne doit pas voler le geste pendant la signature
    onPanResponderTerminationRequest: () => false,
    onPanResponderGrant: (e) => { verrou.current(false); traits.current.push([point(e.nativeEvent.locationX, e.nativeEvent.locationY)]); rafraichir((n) => n + 1); },
    onPanResponderMove: (e) => {
      traits.current[traits.current.length - 1]?.push(point(e.nativeEvent.locationX, e.nativeEvent.locationY));
      rafraichir((n) => n + 1);
    },
    onPanResponderTerminate: () => verrou.current(true),
    onPanResponderRelease: () => { verrou.current(true); envoyer(); },
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }), []);
  const envoyer = () => onChange(traits.current.map((t) => t.map(([x, y]) => [Math.round(x * 1e4) / 1e4, Math.round(y * 1e4) / 1e4] as [number, number])));

  const effacer = () => { traits.current = []; onChange([]); rafraichir((n) => n + 1); };
  const chemin = (t: [number, number][]) => t.map(([x, y], i) => `${i ? 'L' : 'M'}${(x * 300).toFixed(1)} ${(y * 100).toFixed(1)}`).join(' ');

  return (
    <View>
      <View {...geste.panHandlers} onLayout={(e: LayoutChangeEvent) => { taille.current = { l: e.nativeEvent.layout.width, h: e.nativeEvent.layout.height }; }}
        accessibilityLabel="Zone de signature du client" accessibilityHint="Le client signe avec le doigt"
        style={{ aspectRatio: 3, borderWidth: 1.5, borderStyle: 'dashed', borderColor: C.pointille, borderRadius: 12, backgroundColor: '#fff', overflow: 'hidden' }}>
        <Svg width="100%" height="100%" viewBox="0 0 300 100" pointerEvents="none">
          {traits.current.map((t, i) => <Path key={i} d={chemin(t)} stroke={C.bleu} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round" fill="none" />)}
        </Svg>
        {traits.current.length === 0 && (
          <T pointerEvents="none" style={{ position: 'absolute', bottom: 10, left: 0, right: 0, textAlign: 'center', color: C.doux, fontSize: 13 }}>Signature du client</T>
        )}
      </View>
      <Pressable onPress={effacer} accessibilityRole="button" style={{ alignSelf: 'flex-end', minHeight: 40, justifyContent: 'center', paddingHorizontal: 8 }}>
        <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>Effacer</T>
      </Pressable>
    </View>
  );
}
