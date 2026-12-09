// Composants et couleurs partagés — charte Shalom Ekenge Services
import Feather from '@expo/vector-icons/Feather';
import * as Haptics from 'expo-haptics';
import React from 'react';
import { AccessibilityInfo, ActivityIndicator, Animated, Easing, Modal, PanResponder, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, TextInputProps, View, ViewStyle } from 'react-native';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

export const C = {
  bleu: '#0B1F3A', bleu2: '#132B4D', bleuClair: '#EEF2F8',
  or: '#F28705', orClair: '#FFF4E5', orTexte: '#8A4600', orSurBleu: '#F7A63B',
  fond: '#F4F6F9', carte: '#FFFFFF', texte: '#0B1F3A', texte2: '#475467', doux: '#5D6B7E', trait: '#E5E5E5', traitFin: '#EEF0F3', champ: '#C3CAD4',
  menuTexte: '#C9D3E1',
  ok: '#157347', okFond: '#E3F4EA', danger: '#B42318', dangerFond: '#FDECEA', alerte: '#8A4600', alerteFond: '#FFF4E5',
  // Mêmes valeurs que les variables CSS du web (public/css/app.css)
  okBord: '#BFE3CD', dangerBord: '#E8A39C', alerteBord: '#F8D3A0', piste: '#E9EDF2', orPastille: '#FFE6C4', pointille: '#9FAEC3', gris: '#B9C4D4',
  orBord: '#C96F00', orSurvol: '#E07A00', desactive: '#E4E7EC', desactiveTexte: '#6B7685',
  // anciens noms encore utilisés par quelques écrans
  marque: '#0B1F3A', marqueFonce: '#0B1F3A', marqueClair: '#EEF2F8',
};

/** Polices de la charte : Montserrat pour les titres et les chiffres, Open Sans pour le texte. */
/**
 * Plafond du grossissement du texte réglé dans le téléphone : au-delà, les cartes et les boutons débordent.
 * 1,3 laisse un texte nettement plus grand aux malvoyants sans casser la mise en page.
 */
export const GROSSISSEMENT_MAX = 1.3;

export const P = {
  titre: 'Montserrat_700Bold', titreFort: 'Montserrat_800ExtraBold',
  texte: 'OpenSans_400Regular', texteMoyen: 'OpenSans_600SemiBold', texteGras: 'OpenSans_700Bold',
};

export type NomIcone = React.ComponentProps<typeof Feather>['name'];
/** Icône Feather, masquée des lecteurs d'écran (décorative). */
export const Icone = ({ nom, taille = 20, couleur = C.texte }: { nom: NomIcone; taille?: number; couleur?: string }) =>
  <Feather name={nom} size={taille} color={couleur} accessibilityElementsHidden importantForAccessibility="no" />;

/** Carte blanche ; cliquable si onPress est fourni. */
export function Carte({ children, style, onPress, accessibilityLabel }: { children: React.ReactNode; style?: ViewStyle | ViewStyle[]; onPress?: () => void; accessibilityLabel?: string }) {
  if (onPress) {
    return <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel}
      style={({ pressed }) => [s.carte, style, pressed && { opacity: 0.75 }]}>{children}</Pressable>;
  }
  return <View style={[s.carte, style]}>{children}</View>;
}

/**
 * Même règle que le web (.btn) : plein et or = orange, texte bleu nuit, liseré foncé — un seul par écran ;
 * clair = action secondaire (Annuler, Modifier) ; tertiaire = action répétée dans une liste ; danger = action destructrice.
 * Désactivé : gris (jamais un orange pâle).
 */
export function Bouton({ titre, onPress, variante = 'plein', charge, desactive, icone }: {
  titre: string; onPress: () => void; variante?: 'plein' | 'or' | 'clair' | 'danger' | 'tertiaire'; charge?: boolean; desactive?: boolean; icone?: NomIcone;
}) {
  const principal = variante === 'plein' || variante === 'or';
  const inactif = !!desactive && !charge;
  // [fond, texte, bord, fond appuyé]
  const [fond, texte, bord, appuye] = inactif ? [C.desactive, C.desactiveTexte, C.desactive, C.desactive] : {
    plein: [C.or, C.bleu, C.orBord, C.orSurvol], or: [C.or, C.bleu, C.orBord, C.orSurvol],
    clair: ['#fff', C.bleu, C.champ, C.traitFin], danger: ['#fff', C.danger, C.dangerBord, C.dangerFond],
    tertiaire: ['transparent', C.bleu, 'transparent', C.bleuClair],
  }[variante];
  return (
    <Pressable onPress={onPress} disabled={charge || desactive} accessibilityRole="button" accessibilityLabel={titre} accessibilityState={{ disabled: !!(charge || desactive), busy: !!charge }}
      style={({ pressed }) => [s.bouton, variante === 'tertiaire' && { minHeight: 44, paddingHorizontal: 10 }, { backgroundColor: pressed ? appuye : fond, borderColor: bord },
        pressed && principal && { transform: [{ scale: 0.98 }] }, Platform.OS === 'web' && ({ outlineStyle: 'none' } as any)]}>
      {charge ? <ActivityIndicator color={texte} /> : (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          {icone && <Icone nom={icone} taille={18} couleur={texte} />}
          <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={[s.boutonTexte, { color: texte }]}>{titre}</Text>
        </View>
      )}
    </Pressable>
  );
}

/** Champ de saisie avec libellé, icône facultative et bordure bleu nuit au focus. */
export function Champ({ libelle, icone, ...props }: TextInputProps & { libelle: string; icone?: NomIcone }) {
  const [focus, setFocus] = React.useState(false);
  return (
    <View style={{ marginBottom: 14 }}>
      <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={s.libelle}>{libelle}</Text>
      <View>
        <TextInput maxFontSizeMultiplier={GROSSISSEMENT_MAX} placeholderTextColor="#8A96A8" {...props} accessibilityLabel={libelle}
          onFocus={(e) => { setFocus(true); props.onFocus?.(e); }} onBlur={(e) => { setFocus(false); props.onBlur?.(e); }}
          style={[s.champ, props.multiline && { minHeight: 88, textAlignVertical: 'top', paddingTop: 12 }, focus && s.champFocus, icone && { paddingLeft: 44 }, props.style]} />
        {icone && <View pointerEvents="none" style={{ position: 'absolute', left: 14, top: 6, bottom: 0, justifyContent: 'center' }}><Icone nom={icone} taille={18} couleur={focus ? C.bleu : C.doux} /></View>}
      </View>
    </View>
  );
}

/** Barre de recherche : loupe, effacement, lancement au clavier (et dès qu'on efface). */
export function BarreRecherche({ valeur, onChange, onLancer, placeholder, libelle, autoFocus }: {
  valeur: string; onChange: (v: string) => void; onLancer: (v: string) => void; placeholder: string; libelle: string; autoFocus?: boolean;
}) {
  const [focus, setFocus] = React.useState(false);
  return (
    <View style={[s.recherche, focus && s.champFocus]}>
      <Icone nom="search" taille={18} couleur={C.doux} />
      <TextInput maxFontSizeMultiplier={GROSSISSEMENT_MAX} value={valeur} onChangeText={onChange} onSubmitEditing={() => onLancer(valeur.trim())} placeholder={placeholder} placeholderTextColor="#8A96A8"
        returnKeyType="search" autoFocus={autoFocus} autoCorrect={false} accessibilityLabel={libelle} onFocus={() => setFocus(true)} onBlur={() => setFocus(false)}
        style={[{ flex: 1, minHeight: 46, fontSize: 16, fontFamily: P.texte, color: C.texte, paddingHorizontal: 8 }, Platform.OS === 'web' && ({ outlineStyle: 'none' } as any)]} />
      {valeur !== '' && (
        <Pressable onPress={() => { onChange(''); onLancer(''); }} accessibilityRole="button" accessibilityLabel="Effacer la recherche" hitSlop={10}
          style={{ width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: C.traitFin }}>
          <Icone nom="x" taille={16} couleur={C.texte2} />
        </Pressable>
      )}
    </View>
  );
}

/**
 * Règles communes au web et au mobile :
 * - Segment : bascule courte (période, Toutes / Les miennes) — piste grise et pastille blanche (web : .segments)
 * - Onglets : changer de vue dans une liste — texte souligné d'or (web : .vues, .onglets)
 * - Choix : option d'un formulaire — pastille bleu nuit quand elle est choisie (web : .choix-segment)
 */
export function Onglets<V extends string>({ options, valeur, onChange }: { options: { valeur: V; texte: string }[]; valeur: V; onChange: (v: V) => void }) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} accessibilityRole="tablist" style={s.onglets} contentContainerStyle={{ gap: 4 }}>
      {options.map((o) => {
        const actif = o.valeur === valeur;
        return (
          <Pressable key={o.valeur} onPress={() => { if (!actif) vibrer(); onChange(o.valeur); }} accessibilityRole="tab" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
            style={[s.onglet, actif && s.ongletActif, Platform.OS === 'web' && ({ outlineStyle: 'none' } as any)]}>
            <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontSize: 14, fontFamily: actif ? P.texteGras : P.texte, color: actif ? C.texte : C.texte2 }} numberOfLines={1}>{o.texte}</Text>
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

/** Bascule courte (période, Toutes / Les miennes) : piste grise et pastille blanche. */
export function Segment<V extends string>({ options, valeur, onChange }: { options: { valeur: V; texte: string }[]; valeur: V; onChange: (v: V) => void }) {
  return (
    <View accessibilityRole="tablist" style={s.segment}>
      {options.map((o) => {
        const actif = o.valeur === valeur;
        return (
          <Pressable key={o.valeur} onPress={() => { vibrer(); onChange(o.valeur); }} accessibilityRole="tab" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
            style={[s.segmentOption, actif && s.segmentActif, Platform.OS === 'web' && ({ outlineStyle: 'none' } as any)]}>
            <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontSize: 14, fontFamily: actif ? P.texteGras : P.texteMoyen, color: actif ? C.bleu : C.texte2 }} numberOfLines={1}>{o.texte}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/** Retour tactile discret ; sans effet sur le web. */
export function vibrer(type: 'succes' | 'erreur' | 'leger' = 'leger') {
  if (Platform.OS === 'web') return;
  try {
    if (type === 'leger') Haptics.selectionAsync();
    else Haptics.notificationAsync(type === 'succes' ? Haptics.NotificationFeedbackType.Success : Haptics.NotificationFeedbackType.Error);
  } catch { /* appareil sans moteur de vibration */ }
}

type Option<T> = { valeur: T; texte: string; detail?: string };

/** Choix unique : pastilles pour une courte liste, panneau du bas (avec recherche) au-delà de 5 options. */
export function Choix<T extends string | number | null>({ libelle, options, valeur, onChange, mode }: {
  libelle: string; options: Option<T>[]; valeur: T; onChange: (v: T) => void; mode?: 'pastilles' | 'feuille';
}) {
  const [ouvert, setOuvert] = React.useState(false);
  const enFeuille = mode ? mode === 'feuille' : options.length > 5;
  if (enFeuille) {
    const choisi = options.find((o) => o.valeur === valeur);
    return (
      <View style={{ marginBottom: 14 }}>
        <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={s.libelle}>{libelle}</Text>
        <Pressable onPress={() => setOuvert(true)} accessibilityRole="button" accessibilityLabel={`${libelle} : ${choisi?.texte ?? 'à choisir'}`} accessibilityHint="Ouvre la liste des choix"
          style={({ pressed }) => [s.champ, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }, pressed && { borderColor: C.bleu }]}>
          <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontFamily: P.texte, fontSize: 16, color: choisi ? C.texte : '#8A96A8', flex: 1 }} numberOfLines={1}>{choisi?.texte ?? 'Choisir…'}</Text>
          <Icone nom="chevron-down" taille={20} couleur={C.texte2} />
        </Pressable>
        <FeuilleChoix visible={ouvert} titre={libelle} options={options} valeur={valeur} onFermer={() => setOuvert(false)}
          onChoisir={(v) => { vibrer(); onChange(v); setOuvert(false); }} />
      </View>
    );
  }
  return (
    <View style={{ marginBottom: 14 }}>
      <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={s.libelle}>{libelle}</Text>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 6 }}>
        {options.map((o) => {
          const actif = o.valeur === valeur;
          return (
            <Pressable key={String(o.valeur)} onPress={() => { if (!actif) vibrer(); onChange(o.valeur); }} accessibilityRole="radio" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
              style={[s.puce, actif && { backgroundColor: C.bleu, borderColor: C.bleu }]}>
              <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ color: actif ? '#fff' : C.texte, fontSize: 14, fontFamily: actif ? P.texteMoyen : P.texte }}>{o.texte}</Text>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const JOURS_SEMAINE = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
const iso = (a: number, m: number, j: number) => `${a}-${String(m + 1).padStart(2, '0')}-${String(j).padStart(2, '0')}`;

/** Grille d'un mois (semaines commençant le lundi) : cases vides avant le 1er, puis les jours. */
export function grilleMois(annee: number, mois: number): (number | null)[] {
  const decalage = (new Date(annee, mois, 1).getDay() + 6) % 7;
  const nb = new Date(annee, mois + 1, 0).getDate();
  return [...Array(decalage).fill(null), ...Array.from({ length: nb }, (_, i) => i + 1)];
}

/**
 * Champ date (aaaa-mm-jj) avec calendrier dans un panneau du bas — en pur JavaScript, sans module natif.
 * min / max (aaaa-mm-jj) grisent les jours hors limites.
 */
export function ChampDate({ libelle, valeur, onChange, min, max }: { libelle: string; valeur: string; onChange: (v: string) => void; min?: string; max?: string }) {
  const [ouvert, setOuvert] = React.useState(false);
  const base = valeur || min || new Date().toISOString().slice(0, 10);
  const [vue, setVue] = React.useState({ a: +base.slice(0, 4), m: +base.slice(5, 7) - 1 });
  const marges = useSafeAreaInsets();
  React.useEffect(() => { if (ouvert) setVue({ a: +base.slice(0, 4), m: +base.slice(5, 7) - 1 }); }, [ouvert]); // eslint-disable-line react-hooks/exhaustive-deps
  const d = valeur ? new Date(+valeur.slice(0, 4), +valeur.slice(5, 7) - 1, +valeur.slice(8, 10)) : null;
  const lisible = d ? `${JOURS_SEMAINE[(d.getDay() + 6) % 7]} ${d.getDate()} ${MOIS[d.getMonth()]} ${d.getFullYear()}` : 'Choisir une date';
  const changerMois = (n: number) => setVue(({ a, m }) => { const x = new Date(a, m + n, 1); return { a: x.getFullYear(), m: x.getMonth() }; });
  const moisAvantMin = !!min && iso(vue.a, vue.m, 1) <= min;
  const moisApresMax = !!max && iso(vue.a, vue.m, new Date(vue.a, vue.m + 1, 0).getDate()) >= max;
  const rond = { width: 40, height: 40, borderRadius: 20, alignItems: 'center' as const, justifyContent: 'center' as const };
  return (
    <View style={{ marginBottom: 14 }}>
      <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={s.libelle}>{libelle}</Text>
      <Pressable onPress={() => setOuvert(true)} accessibilityRole="button" accessibilityLabel={`${libelle} : ${lisible}`} accessibilityHint="Ouvre le calendrier"
        style={({ pressed }) => [s.champ, { flexDirection: 'row', alignItems: 'center', gap: 10 }, pressed && { borderColor: C.bleu }]}>
        <Icone nom="calendar" taille={18} couleur={C.texte2} />
        <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontFamily: P.texte, fontSize: 16, color: d ? C.texte : '#8A96A8', flex: 1 }} numberOfLines={1}>{lisible}</Text>
        <Icone nom="chevron-down" taille={20} couleur={C.texte2} />
      </Pressable>
      <Modal visible={ouvert} transparent animationType="slide" onRequestClose={() => setOuvert(false)} statusBarTranslucent>
        <View style={{ flex: 1, justifyContent: 'flex-end' }}>
          <Pressable onPress={() => setOuvert(false)} accessibilityRole="button" accessibilityLabel="Fermer le calendrier" style={[StyleSheet.absoluteFill, { backgroundColor: 'rgba(11,31,58,.45)' }]} />
          <View accessibilityViewIsModal style={{ backgroundColor: '#fff', borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 16, paddingTop: 8, paddingBottom: 16 + marges.bottom }}>
            <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: C.champ, marginBottom: 12 }} />
            <View style={[s.ligne, { marginBottom: 8 }]}>
              <Pressable onPress={() => changerMois(-1)} disabled={moisAvantMin} accessibilityRole="button" accessibilityLabel="Mois précédent" style={[rond, { backgroundColor: C.fond, opacity: moisAvantMin ? 0.35 : 1 }]}><Icone nom="chevron-left" taille={20} /></Pressable>
              <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} accessibilityRole="header" accessibilityLiveRegion="polite" style={{ fontFamily: P.titre, fontSize: 17, color: C.texte }}>{MOIS[vue.m].replace(/^./, (c) => c.toUpperCase())} {vue.a}</Text>
              <Pressable onPress={() => changerMois(1)} disabled={moisApresMax} accessibilityRole="button" accessibilityLabel="Mois suivant" style={[rond, { backgroundColor: C.fond, opacity: moisApresMax ? 0.35 : 1 }]}><Icone nom="chevron-right" taille={20} /></Pressable>
            </View>
            <View style={{ flexDirection: 'row' }}>
              {JOURS_SEMAINE.map((j) => <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} key={j} importantForAccessibility="no" style={{ flex: 1, textAlign: 'center', fontFamily: P.texteMoyen, fontSize: 12, color: C.doux, paddingVertical: 6 }}>{j.slice(0, 3)}</Text>)}
            </View>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
              {grilleMois(vue.a, vue.m).map((j, i) => {
                if (j === null) return <View key={'v' + i} style={{ width: `${100 / 7}%`, height: 46 }} />;
                const v = iso(vue.a, vue.m, j);
                const hors = (!!min && v < min) || (!!max && v > max);
                const actif = v === valeur;
                const auj = v === iso(new Date().getFullYear(), new Date().getMonth(), new Date().getDate());
                const jd = new Date(vue.a, vue.m, j);
                return (
                  <View key={v} style={{ width: `${100 / 7}%`, height: 46, alignItems: 'center', justifyContent: 'center' }}>
                    <Pressable disabled={hors} onPress={() => { vibrer(); onChange(v); setOuvert(false); }}
                      accessibilityRole="button" accessibilityState={{ selected: actif, disabled: hors }}
                      accessibilityLabel={`${JOURS_SEMAINE[(jd.getDay() + 6) % 7]} ${j} ${MOIS[vue.m]}${auj ? ", aujourd'hui" : ''}`}
                      style={({ pressed }) => [rond, actif ? { backgroundColor: C.bleu } : auj ? { borderWidth: 1.5, borderColor: C.or } : null, pressed && !actif && { backgroundColor: C.fond }]}>
                      <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontFamily: actif ? P.texteGras : P.texte, fontSize: 15, color: actif ? '#fff' : hors ? C.gris : C.texte }}>{j}</Text>
                    </Pressable>
                  </View>
                );
              })}
            </View>
          </View>
        </View>
      </Modal>
    </View>
  );
}

/** Panneau qui monte du bas de l'écran, avec recherche quand la liste est longue. */
export function FeuilleChoix<T extends string | number | null>({ visible, titre, options, valeur, onChoisir, onFermer }: {
  visible: boolean; titre: string; options: Option<T>[]; valeur: T; onChoisir: (v: T) => void; onFermer: () => void;
}) {
  const [q, setQ] = React.useState('');
  const marges = useSafeAreaInsets();
  React.useEffect(() => { if (!visible) setQ(''); }, [visible]);
  const sansAccent = (x: string) => x.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const filtrees = q ? options.filter((o) => sansAccent(o.texte + ' ' + (o.detail ?? '')).includes(sansAccent(q))) : options;
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onFermer} statusBarTranslucent>
      <KeyboardAvoidingView behavior="padding" automaticOffset style={{ flex: 1, justifyContent: 'flex-end' }}>
        <Pressable onPress={onFermer} accessibilityRole="button" accessibilityLabel="Fermer la liste" style={[StyleSheet.absoluteFill, { backgroundColor: 'rgba(11,31,58,.45)' }]} />
        <View accessibilityViewIsModal style={{ maxHeight: '78%', backgroundColor: '#fff', borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 16, paddingTop: 8, paddingBottom: 16 + marges.bottom }}>
          <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: C.champ, marginBottom: 12 }} />
          <View style={[s.ligne, { marginBottom: 12 }]}>
            <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} accessibilityRole="header" style={{ fontFamily: P.titre, fontSize: 18, color: C.texte }}>{titre}</Text>
            <Pressable onPress={onFermer} accessibilityRole="button" accessibilityLabel="Fermer" style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: C.fond, alignItems: 'center', justifyContent: 'center' }}>
              <Icone nom="x" taille={20} />
            </Pressable>
          </View>
          {options.length > 8 && (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, height: 46, paddingHorizontal: 14, borderRadius: 12, backgroundColor: C.fond, marginBottom: 8 }}>
              <Icone nom="search" taille={18} couleur={C.doux} />
              <TextInput maxFontSizeMultiplier={GROSSISSEMENT_MAX} value={q} onChangeText={setQ} placeholder="Rechercher…" placeholderTextColor="#8A96A8" accessibilityLabel={`Filtrer : ${titre}`}
                style={{ flex: 1, fontFamily: P.texte, fontSize: 16, color: C.texte }} />
            </View>
          )}
          <ScrollView keyboardShouldPersistTaps="handled" accessibilityRole="list">
            {filtrees.length === 0 && <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={[s.note, { padding: 12 }]}>Aucun résultat.</Text>}
            {filtrees.map((o) => {
              const actif = o.valeur === valeur;
              return (
                <Pressable key={String(o.valeur)} onPress={() => onChoisir(o.valeur)} accessibilityRole="radio" accessibilityState={{ selected: actif }} accessibilityLabel={o.texte}
                  style={({ pressed }) => [{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 56, paddingHorizontal: 12, borderRadius: 12 }, actif && { backgroundColor: C.bleuClair }, pressed && { backgroundColor: C.fond }]}>
                  <View style={{ flex: 1 }}>
                    <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ fontFamily: actif ? P.texteGras : P.texteMoyen, fontSize: 16, color: C.texte }}>{o.texte}</Text>
                    {!!o.detail && <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={[s.note, { marginTop: 1 }]}>{o.detail}</Text>}
                  </View>
                  {actif && <Icone nom="check" taille={22} couleur={C.bleu} />}
                </Pressable>
              );
            })}
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

/** Bouton d'action principal flottant, au-dessus de la barre d'onglets. */
export function BoutonFlottant({ libelle, icone = 'plus', onPress }: { libelle: string; icone?: NomIcone; onPress: () => void }) {
  return (
    <Pressable onPress={() => { vibrer(); onPress(); }} accessibilityRole="button" accessibilityLabel={libelle}
      style={({ pressed }) => [{ position: 'absolute', right: 20, bottom: 30, width: 60, height: 60, borderRadius: 18, backgroundColor: C.or, borderWidth: 1, borderColor: C.orBord, alignItems: 'center', justifyContent: 'center',
        shadowColor: C.bleu, shadowOpacity: 0.3, shadowRadius: 14, shadowOffset: { width: 0, height: 8 }, elevation: 10 },
        Platform.OS === 'web' && ({ outlineStyle: 'none' } as any), pressed && { transform: [{ scale: 0.94 }], backgroundColor: C.orSurvol }]}>
      <Icone nom={icone} taille={28} couleur={C.bleu} />
    </Pressable>
  );
}

/** Ligne qu'on balaie vers la gauche pour déclencher une action (ex. marquer une relance comme faite). */
export function Balayable({ children, libelle, icone = 'check', onAction, onPress, accessibilityLabel }: {
  children: React.ReactNode; libelle: string; icone?: NomIcone; onAction: () => void; onPress?: () => void; accessibilityLabel?: string;
}) {
  const x = React.useRef(new Animated.Value(0)).current;
  const glisse = React.useRef(false); // vrai pendant un balayage : le toucher n'ouvre pas la ligne
  const largeur = 96;
  const lacher = (dx: number) => {
    setTimeout(() => { glisse.current = false; }, 350);
    if (dx < -largeur) {
      vibrer('succes');
      Animated.timing(x, { toValue: -500, duration: 180, useNativeDriver: Platform.OS !== 'web' }).start(() => { onAction(); x.setValue(0); });
    } else {
      Animated.spring(x, { toValue: 0, useNativeDriver: Platform.OS !== 'web', bounciness: 6 }).start();
    }
  };
  const horizontal = (g: { dx: number; dy: number }) => Math.abs(g.dx) > 12 && Math.abs(g.dx) > Math.abs(g.dy) * 1.5;
  const geste = React.useRef(PanResponder.create({
    // Capture : dès que le geste est horizontal, la carte ne reçoit plus le toucher (pas d'ouverture de la fiche)
    onMoveShouldSetPanResponderCapture: (_, g) => horizontal(g),
    onMoveShouldSetPanResponder: (_, g) => horizontal(g),
    onPanResponderTerminationRequest: () => false,
    onPanResponderGrant: () => { glisse.current = true; },
    onPanResponderMove: (_, g) => { glisse.current = true; x.setValue(Math.min(0, Math.max(-largeur * 1.6, g.dx))); },
    onPanResponderRelease: (_, g) => lacher(g.dx),
    onPanResponderTerminate: () => lacher(0),
  })).current;
  return (
    <View style={{ marginBottom: 8, borderRadius: 16, overflow: 'hidden' }}
      accessibilityActions={[{ name: 'magicTap', label: libelle }, { name: 'longpress', label: libelle }]}
      onAccessibilityAction={() => { vibrer('succes'); onAction(); }}>
      <Animated.View style={{ position: 'absolute', left: 0, right: 0, top: 0, bottom: 0, backgroundColor: C.ok, borderRadius: 16, alignItems: 'flex-end', justifyContent: 'center',
        opacity: x.interpolate({ inputRange: [-40, -4, 0], outputRange: [1, 0, 0], extrapolate: 'clamp' }) }}>
        <View style={{ width: largeur, alignItems: 'center', gap: 4 }}>
          <Icone nom={icone} taille={22} couleur="#fff" />
          <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ color: '#fff', fontFamily: P.texteGras, fontSize: 13 }}>{libelle}</Text>
        </View>
      </Animated.View>
      <Animated.View {...geste.panHandlers} style={{ transform: [{ translateX: x }] }}>
        {onPress ? (
          <Pressable onPress={() => { if (!glisse.current) onPress(); }} accessibilityRole="button" accessibilityLabel={accessibilityLabel}
            accessibilityHint={`Balayer vers la gauche ou appui long : ${libelle}`} style={({ pressed }) => pressed && { opacity: 0.8 }}>{children}</Pressable>
        ) : children}
      </Animated.View>
    </View>
  );
}

/** Bloc gris animé qui annonce un contenu en cours de chargement. */
export function Squelette({ largeur = '100%', hauteur = 14, rayon = 6, style }: { largeur?: number | `${number}%`; hauteur?: number; rayon?: number; style?: ViewStyle }) {
  const o = React.useRef(new Animated.Value(0.55)).current;
  React.useEffect(() => {
    let boucle: Animated.CompositeAnimation | null = null;
    AccessibilityInfo.isReduceMotionEnabled().then((reduit) => {
      if (reduit) return;
      boucle = Animated.loop(Animated.sequence([
        Animated.timing(o, { toValue: 1, duration: 700, easing: Easing.inOut(Easing.ease), useNativeDriver: Platform.OS !== 'web' }),
        Animated.timing(o, { toValue: 0.55, duration: 700, easing: Easing.inOut(Easing.ease), useNativeDriver: Platform.OS !== 'web' }),
      ]));
      boucle.start();
    }).catch(() => {});
    return () => boucle?.stop();
  }, [o]);
  return <Animated.View style={[{ width: largeur, height: hauteur, borderRadius: rayon, backgroundColor: '#E3E8EF', opacity: o }, style]} />;
}

/** Message éphémère en bas de l'écran (confirmation d'une action). */
export function Toast({ texte, onFin }: { texte: string | null; onFin: () => void }) {
  const y = React.useRef(new Animated.Value(0)).current;
  React.useEffect(() => {
    if (!texte) return;
    vibrer('succes');
    AccessibilityInfo.announceForAccessibility?.(texte);
    y.setValue(0);
    Animated.timing(y, { toValue: 1, duration: 220, useNativeDriver: Platform.OS !== 'web' }).start();
    const t = setTimeout(onFin, 4500);
    return () => clearTimeout(t);
  }, [texte, onFin, y]);
  if (!texte) return null;
  return (
    <Animated.View accessibilityLiveRegion="polite" style={{ position: 'absolute', left: 16, right: 16, bottom: 16, opacity: y, transform: [{ translateY: y.interpolate({ inputRange: [0, 1], outputRange: [16, 0] }) }] }}>
      <Pressable onPress={onFin} accessibilityRole="button" accessibilityLabel={`${texte}. Toucher pour fermer.`}
        style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 14, backgroundColor: C.bleu, shadowColor: C.bleu, shadowOpacity: 0.3, shadowRadius: 14, shadowOffset: { width: 0, height: 8 }, elevation: 10 }}>
        <View style={{ width: 28, height: 28, borderRadius: 14, backgroundColor: C.ok, alignItems: 'center', justifyContent: 'center' }}><Icone nom="check" taille={16} couleur="#fff" /></View>
        <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ flex: 1, color: '#fff', fontFamily: P.texteMoyen, fontSize: 14, lineHeight: 20 }}>{texte}</Text>
      </Pressable>
    </Animated.View>
  );
}

/** Petite étiquette de statut : neutre, ok, danger, alerte, marque. */
export function Badge({ texte, ton = 'neutre' }: { texte: string; ton?: 'neutre' | 'ok' | 'danger' | 'alerte' | 'marque' }) {
  const [fond, coul] = {
    neutre: [C.traitFin, C.texte2], ok: [C.okFond, C.ok], danger: [C.dangerFond, C.danger], alerte: [C.alerteFond, C.alerte], marque: [C.bleuClair, C.bleu],
  }[ton];
  return <View style={[s.badge, { backgroundColor: fond }]}><Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ color: coul, fontSize: 12, fontFamily: P.texteGras }}>{texte}</Text></View>;
}

/** Message d'erreur, d'alerte ou de succès avec icône (annoncé aux lecteurs d'écran). */
export function Message({ texte, ton = 'danger' }: { texte: string | null; ton?: 'ok' | 'danger' | 'alerte' }) {
  if (!texte) return null;
  const [fond, coul, bord, icone] = ({
    ok: [C.okFond, '#14573A', C.okBord, 'check-circle'], danger: [C.dangerFond, '#8C1D18', '#F6C7C2', 'alert-triangle'], alerte: [C.alerteFond, '#6B3700', C.alerteBord, 'alert-circle'],
  } as const)[ton];
  return (
    <View accessibilityRole={ton === 'danger' ? 'alert' : undefined} accessibilityLiveRegion="polite" style={[s.message, { backgroundColor: fond, borderColor: bord }]}>
      <Icone nom={icone} taille={18} couleur={coul} />
      <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={{ color: coul, flex: 1, fontFamily: P.texte, fontSize: 14, lineHeight: 20 }}>{texte}</Text>
    </View>
  );
}

/** Barre de progression (avancement d'un projet, budget). */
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
  return <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} {...props} style={[{ fontFamily: P.texte, color: C.texte, fontSize: 15 }, plat, { fontFamily: famille, fontWeight: undefined }]} />;
}

/** Titre de section (rôle « en-tête » pour l'accessibilité). */
export const Titre = ({ children }: { children: React.ReactNode }) => <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} accessibilityRole="header" style={s.titre}>{children}</Text>;
/** Texte secondaire gris. */
export const Note = ({ children }: { children: React.ReactNode }) => <Text maxFontSizeMultiplier={GROSSISSEMENT_MAX} style={s.note}>{children}</Text>;
/** Chargement : des blocs gris à la forme du contenu, plutôt qu'une roue qui tourne. */
export const Chargement = ({ lignes = 3 }: { lignes?: number }) => (
  <View accessibilityRole="progressbar" accessibilityLabel="Chargement en cours" accessibilityState={{ busy: true }}>
    {Array.from({ length: lignes }).map((_, i) => (
      <View key={i} style={[s.carte, { flexDirection: 'row', alignItems: 'center', gap: 12 }]}>
        <Squelette largeur={44} hauteur={44} rayon={12} />
        <View style={{ flex: 1, gap: 8 }}><Squelette largeur={i % 2 ? '55%' : '72%'} hauteur={13} /><Squelette largeur="40%" hauteur={11} /></View>
      </View>
    ))}
  </View>
);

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
  recherche: { flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: C.champ, borderRadius: 12, paddingLeft: 14, paddingRight: 8, backgroundColor: '#fff', marginBottom: 12 },
  segment: { flexDirection: 'row', backgroundColor: C.piste, borderRadius: 12, padding: 4, marginBottom: 12 },
  segmentOption: { flex: 1, minHeight: 40, borderRadius: 9, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 8 },
  onglets: { flexGrow: 0, borderBottomWidth: 1, borderBottomColor: C.trait, marginBottom: 14 },
  onglet: { paddingHorizontal: 12, minHeight: 44, justifyContent: 'center', borderBottomWidth: 3, borderBottomColor: 'transparent', marginBottom: -1 },
  ongletActif: { borderBottomColor: C.or },
  segmentActif: { backgroundColor: '#fff', shadowColor: '#0B1F3A', shadowOpacity: 0.12, shadowRadius: 3, shadowOffset: { width: 0, height: 1 }, elevation: 2 },
});
