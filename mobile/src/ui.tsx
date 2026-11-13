// Composants et couleurs partagés — charte Shalom Ekenge Services
import Feather from '@expo/vector-icons/Feather';
import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, TextInputProps, View, ViewStyle } from 'react-native';

export const C = {
  bleu: '#0B1F3A', bleu2: '#132B4D', bleuClair: '#EEF2F8',
  or: '#F28705', orClair: '#FFF4E5', orTexte: '#8A4600', orSurBleu: '#F7A63B',
  fond: '#F4F6F9', carte: '#FFFFFF', texte: '#0B1F3A', texte2: '#475467', doux: '#5D6B7E', trait: '#E5E5E5', traitFin: '#EEF0F3', champ: '#C3CAD4',
  menuTexte: '#C9D3E1',
  ok: '#157347', okFond: '#E3F4EA', danger: '#B42318', dangerFond: '#FDECEA', alerte: '#8A4600', alerteFond: '#FFF4E5',
  // anciens noms encore utilisés par quelques écrans
  marque: '#0B1F3A', marqueFonce: '#0B1F3A', marqueClair: '#EEF2F8',
};

/** Polices de la charte : Montserrat pour les titres et les chiffres, Open Sans pour le texte. */
export const P = {
  titre: 'Montserrat_700Bold', titreFort: 'Montserrat_800ExtraBold',
  texte: 'OpenSans_400Regular', texteMoyen: 'OpenSans_600SemiBold', texteGras: 'OpenSans_700Bold',
};

export type NomIcone = React.ComponentProps<typeof Feather>['name'];
export const Icone = ({ nom, taille = 20, couleur = C.texte }: { nom: NomIcone; taille?: number; couleur?: string }) =>
  <Feather name={nom} size={taille} color={couleur} accessibilityElementsHidden importantForAccessibility="no" />;

export function Carte({ children, style, onPress, accessibilityLabel }: { children: React.ReactNode; style?: ViewStyle | ViewStyle[]; onPress?: () => void; accessibilityLabel?: string }) {
  if (onPress) {
    return <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel}
      style={({ pressed }) => [s.carte, style, pressed && { opacity: 0.75 }]}>{children}</Pressable>;
  }
  return <View style={[s.carte, style]}>{children}</View>;
}

/** plein = bleu profond ; or = action clé de l'écran (texte bleu) ; clair = contour ; danger = contour rouge. */
export function Bouton({ titre, onPress, variante = 'plein', charge, desactive, icone }: {
  titre: string; onPress: () => void; variante?: 'plein' | 'or' | 'clair' | 'danger'; charge?: boolean; desactive?: boolean; icone?: NomIcone;
}) {
  const fond = { plein: C.bleu, or: C.or, clair: '#fff', danger: '#fff' }[variante];
  const texte = { plein: '#fff', or: C.bleu, clair: C.bleu, danger: C.danger }[variante];
  const bord = { plein: C.bleu, or: C.or, clair: C.champ, danger: '#E8A39C' }[variante];
  return (
    <Pressable onPress={onPress} disabled={charge || desactive} accessibilityRole="button" accessibilityLabel={titre} accessibilityState={{ disabled: !!(charge || desactive), busy: !!charge }}
      style={({ pressed }) => [s.bouton, { backgroundColor: fond, borderColor: bord }, (pressed || charge || desactive) && { opacity: 0.6 }]}>
      {charge ? <ActivityIndicator color={texte} /> : (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          {icone && <Icone nom={icone} taille={18} couleur={texte} />}
          <Text style={[s.boutonTexte, { color: texte }]}>{titre}</Text>
        </View>
      )}
    </Pressable>
  );
}

export function Champ({ libelle, ...props }: TextInputProps & { libelle: string }) {
  const [focus, setFocus] = React.useState(false);
  return (
    <View style={{ marginBottom: 14 }}>
      <Text style={s.libelle}>{libelle}</Text>
      <TextInput placeholderTextColor="#8A96A8" {...props} accessibilityLabel={libelle}
        onFocus={(e) => { setFocus(true); props.onFocus?.(e); }} onBlur={(e) => { setFocus(false); props.onBlur?.(e); }}
        style={[s.champ, props.multiline && { minHeight: 88, textAlignVertical: 'top', paddingTop: 12 }, focus && s.champFocus]} />
    </View>
  );
}

/** Choix unique parmi une courte liste, en pastilles. */
export function Choix<T extends string | number | null>({ libelle, options, valeur, onChange }: {
  libelle: string; options: { valeur: T; texte: string }[]; valeur: T; onChange: (v: T) => void;
}) {
  return (
    <View style={{ marginBottom: 14 }}>
      <Text style={s.libelle}>{libelle}</Text>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 6 }}>
        {options.map((o) => {
          const actif = o.valeur === valeur;
          return (
            <Pressable key={String(o.valeur)} onPress={() => onChange(o.valeur)} accessibilityRole="radio" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
              style={[s.puce, actif && { backgroundColor: C.bleu, borderColor: C.bleu }]}>
              <Text style={{ color: actif ? '#fff' : C.texte, fontSize: 14, fontFamily: actif ? P.texteMoyen : P.texte }}>{o.texte}</Text>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

export function Badge({ texte, ton = 'neutre' }: { texte: string; ton?: 'neutre' | 'ok' | 'danger' | 'alerte' | 'marque' }) {
  const [fond, coul] = {
    neutre: [C.traitFin, C.texte2], ok: [C.okFond, C.ok], danger: [C.dangerFond, C.danger], alerte: [C.alerteFond, C.alerte], marque: [C.bleuClair, C.bleu],
  }[ton];
  return <View style={[s.badge, { backgroundColor: fond }]}><Text style={{ color: coul, fontSize: 12, fontFamily: P.texteGras }}>{texte}</Text></View>;
}

export function Message({ texte, ton = 'danger' }: { texte: string | null; ton?: 'ok' | 'danger' | 'alerte' }) {
  if (!texte) return null;
  const [fond, coul, bord, icone] = ({
    ok: [C.okFond, '#14573A', '#BFE3CD', 'check-circle'], danger: [C.dangerFond, '#8C1D18', '#F6C7C2', 'alert-triangle'], alerte: [C.alerteFond, '#6B3700', '#F8D3A0', 'alert-circle'],
  } as const)[ton];
  return (
    <View accessibilityRole={ton === 'danger' ? 'alert' : undefined} accessibilityLiveRegion="polite" style={[s.message, { backgroundColor: fond, borderColor: bord }]}>
      <Icone nom={icone} taille={18} couleur={coul} />
      <Text style={{ color: coul, flex: 1, fontFamily: P.texte, fontSize: 14, lineHeight: 20 }}>{texte}</Text>
    </View>
  );
}

export function Barre({ pct, ton }: { pct: number; ton?: 'alerte' | 'danger' | null }) {
  return (
    <View style={s.barre} accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: 100, now: Math.round(pct) }}>
      <View style={{ width: `${Math.max(0, Math.min(100, pct))}%`, height: '100%', borderRadius: 99, backgroundColor: ton === 'danger' ? C.danger : ton === 'alerte' ? C.or : C.bleu }} />
    </View>
  );
}

/** Texte courant en Open Sans ; fontWeight est traduit vers la graisse de police correspondante. */
export function T({ style, ...props }: React.ComponentProps<typeof Text>) {
  const plat = StyleSheet.flatten(style) || {};
  const graisse = String(plat.fontWeight ?? '');
  const famille = plat.fontFamily ?? (graisse === '700' || graisse === 'bold' || graisse === '800' ? P.texteGras : graisse === '600' || graisse === '500' ? P.texteMoyen : P.texte);
  return <Text {...props} style={[{ fontFamily: P.texte, color: C.texte, fontSize: 15 }, plat, { fontFamily: famille, fontWeight: undefined }]} />;
}

export const Titre = ({ children }: { children: React.ReactNode }) => <Text accessibilityRole="header" style={s.titre}>{children}</Text>;
export const Note = ({ children }: { children: React.ReactNode }) => <Text style={s.note}>{children}</Text>;
export const Chargement = () => <View style={{ padding: 40 }}><ActivityIndicator color={C.bleu} size="large" /></View>;

export const s = StyleSheet.create({
  carte: { backgroundColor: C.carte, borderRadius: 16, borderWidth: 1, borderColor: C.trait, padding: 16, marginBottom: 12 },
  bouton: { borderWidth: 1, borderRadius: 12, paddingHorizontal: 18, minHeight: 52, alignItems: 'center', justifyContent: 'center' },
  boutonTexte: { fontFamily: P.texteGras, fontSize: 15 },
  libelle: { fontSize: 13, fontFamily: P.texteMoyen, color: C.texte },
  champ: { borderWidth: 1, borderColor: C.champ, borderRadius: 12, paddingHorizontal: 14, minHeight: 50, fontSize: 16, fontFamily: P.texte, backgroundColor: '#fff', color: C.texte, marginTop: 6 },
  champFocus: { borderColor: C.bleu, borderWidth: 2 },
  puce: { borderWidth: 1, borderColor: C.champ, borderRadius: 99, paddingHorizontal: 14, minHeight: 40, justifyContent: 'center', backgroundColor: '#fff' },
  badge: { alignSelf: 'flex-start', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 3 },
  message: { flexDirection: 'row', gap: 10, alignItems: 'flex-start', borderRadius: 12, borderWidth: 1, padding: 12, marginBottom: 12 },
  barre: { height: 8, backgroundColor: C.traitFin, borderRadius: 99, overflow: 'hidden', marginVertical: 6 },
  titre: { fontSize: 17, fontFamily: P.titre, color: C.texte, marginBottom: 10 },
  note: { fontSize: 13, fontFamily: P.texte, color: C.texte2, lineHeight: 19 },
  gras: { fontFamily: P.texteMoyen, color: C.texte, fontSize: 15 },
  ligne: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  chiffre: { fontSize: 24, fontFamily: P.titre, color: C.texte, fontVariant: ['tabular-nums'] },
  page: { padding: 16, paddingBottom: 40 },
});
