// Composants et couleurs partagés
import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, TextInputProps, View, ViewStyle } from 'react-native';

export const C = {
  fond: '#f4f6f5', carte: '#ffffff', texte: '#1c2a27', doux: '#5d6e6a', trait: '#dfe5e3',
  marque: '#0f5c4d', marqueFonce: '#0a3f35', marqueClair: '#e3f1ed',
  ok: '#1d7a4f', okFond: '#e2f4ea', danger: '#b3261e', dangerFond: '#fbe9e7', alerte: '#8a5a00', alerteFond: '#fff3d6',
};

export function Carte({ children, style, onPress }: { children: React.ReactNode; style?: ViewStyle; onPress?: () => void }) {
  if (onPress) {
    return <Pressable onPress={onPress} style={({ pressed }) => [s.carte, style, pressed && { opacity: 0.7 }]} accessibilityRole="button">{children}</Pressable>;
  }
  return <View style={[s.carte, style]}>{children}</View>;
}

export function Bouton({ titre, onPress, variante = 'plein', charge, desactive }: {
  titre: string; onPress: () => void; variante?: 'plein' | 'clair' | 'danger'; charge?: boolean; desactive?: boolean;
}) {
  const clair = variante !== 'plein';
  return (
    <Pressable onPress={onPress} disabled={charge || desactive} accessibilityRole="button"
      style={({ pressed }) => [s.bouton, clair && s.boutonClair, variante === 'danger' && { borderColor: '#e0b4b0' }, (pressed || charge || desactive) && { opacity: 0.6 }]}>
      {charge ? <ActivityIndicator color={clair ? C.marque : '#fff'} /> :
        <Text style={[s.boutonTexte, clair && { color: variante === 'danger' ? C.danger : C.marque }]}>{titre}</Text>}
    </Pressable>
  );
}

export function Champ({ libelle, ...props }: TextInputProps & { libelle: string }) {
  return (
    <View style={{ marginBottom: 12 }}>
      <Text style={s.libelle}>{libelle}</Text>
      <TextInput placeholderTextColor="#9aa8a4" {...props} accessibilityLabel={libelle} style={[s.champ, props.multiline && { minHeight: 80, textAlignVertical: 'top' }]} />
    </View>
  );
}

/** Choix unique parmi une courte liste (remplace une liste déroulante). */
export function Choix<T extends string | number | null>({ libelle, options, valeur, onChange }: {
  libelle: string; options: { valeur: T; texte: string }[]; valeur: T; onChange: (v: T) => void;
}) {
  return (
    <View style={{ marginBottom: 12 }}>
      <Text style={s.libelle}>{libelle}</Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 4 }}>
        {options.map((o) => {
          const actif = o.valeur === valeur;
          return (
            <Pressable key={String(o.valeur)} onPress={() => onChange(o.valeur)} accessibilityRole="radio" accessibilityState={{ selected: actif }}
              style={[s.puce, actif && { backgroundColor: C.marque, borderColor: C.marque }]}>
              <Text style={{ color: actif ? '#fff' : C.texte, fontSize: 14 }}>{o.texte}</Text>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

export function Badge({ texte, ton = 'neutre' }: { texte: string; ton?: 'neutre' | 'ok' | 'danger' | 'alerte' | 'marque' }) {
  const couleurs = {
    neutre: ['#e9eeec', '#40514d'], ok: [C.okFond, C.ok], danger: [C.dangerFond, C.danger], alerte: [C.alerteFond, C.alerte], marque: [C.marqueClair, C.marque],
  }[ton];
  return <View style={[s.badge, { backgroundColor: couleurs[0] }]}><Text style={{ color: couleurs[1], fontSize: 12, fontWeight: '600' }}>{texte}</Text></View>;
}

export function Message({ texte, ton = 'danger' }: { texte: string | null; ton?: 'ok' | 'danger' | 'alerte' }) {
  if (!texte) return null;
  const c = { ok: [C.okFond, '#14573a'], danger: [C.dangerFond, '#8c1d18'], alerte: [C.alerteFond, '#6b4700'] }[ton];
  return <View style={[s.message, { backgroundColor: c[0] }]}><Text style={{ color: c[1] }}>{texte}</Text></View>;
}

export function Barre({ pct, ton }: { pct: number; ton?: 'alerte' | 'danger' | null }) {
  return (
    <View style={s.barre}>
      <View style={{ width: `${Math.max(0, Math.min(100, pct))}%`, height: '100%', backgroundColor: ton === 'danger' ? C.danger : ton === 'alerte' ? '#c9862a' : C.marque }} />
    </View>
  );
}

export const Titre = ({ children }: { children: React.ReactNode }) => <Text style={s.titre}>{children}</Text>;
export const Note = ({ children }: { children: React.ReactNode }) => <Text style={s.note}>{children}</Text>;
export const Chargement = () => <View style={{ padding: 40 }}><ActivityIndicator color={C.marque} size="large" /></View>;

export const s = StyleSheet.create({
  carte: { backgroundColor: C.carte, borderRadius: 12, borderWidth: 1, borderColor: C.trait, padding: 14, marginBottom: 12 },
  bouton: { backgroundColor: C.marque, borderWidth: 1, borderColor: C.marque, borderRadius: 8, paddingVertical: 12, paddingHorizontal: 16, alignItems: 'center', minHeight: 46, justifyContent: 'center' },
  boutonClair: { backgroundColor: '#fff' },
  boutonTexte: { color: '#fff', fontWeight: '700', fontSize: 15 },
  libelle: { fontSize: 13, fontWeight: '600', color: '#3a4a46' },
  champ: { borderWidth: 1, borderColor: '#c4cfcb', borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 16, backgroundColor: '#fff', color: C.texte, marginTop: 4 },
  puce: { borderWidth: 1, borderColor: '#c4cfcb', borderRadius: 99, paddingHorizontal: 12, paddingVertical: 7, backgroundColor: '#fff' },
  badge: { alignSelf: 'flex-start', borderRadius: 99, paddingHorizontal: 9, paddingVertical: 2 },
  message: { borderRadius: 8, padding: 12, marginBottom: 12 },
  barre: { height: 8, backgroundColor: '#e6ecea', borderRadius: 99, overflow: 'hidden', marginVertical: 6 },
  titre: { fontSize: 16, fontWeight: '700', color: C.texte, marginBottom: 8 },
  note: { fontSize: 13, color: C.doux },
  gras: { fontWeight: '700', color: C.texte, fontSize: 15 },
  ligne: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  chiffre: { fontSize: 22, fontWeight: '700', color: C.texte },
  page: { padding: 14, paddingBottom: 40 },
});
