// Écran de connexion : identifiant, mot de passe, code 2FA si demandé, choix du serveur.
import React, { useEffect, useState } from 'react';
import { Image, KeyboardAvoidingView, Linking, Platform, Pressable, ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { connecter, dernierServeur, ErreurApi, normaliserServeur, Session } from '../api';
import { Bouton, C, Champ, Icone, Message, P, T } from '../ui';

const SERVEUR_PAR_DEFAUT = 'app.shalomekenge.com';

/** Écran de connexion ; le code 2FA est demandé seulement si le serveur l'exige. */
export default function Connexion({ onConnecte }: { onConnecte: (s: Session) => void }) {
  const [serveur, setServeur] = useState(SERVEUR_PAR_DEFAUT);
  const [modifierServeur, setModifierServeur] = useState(false);
  const [email, setEmail] = useState('');
  const [mdp, setMdp] = useState('');
  const [voirMdp, setVoirMdp] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);
  const [code, setCode] = useState('');
  const [codeRequis, setCodeRequis] = useState(false);

  useEffect(() => { dernierServeur().then((s) => s && setServeur(s.replace(/^https:\/\//, ''))); }, []);

  async function valider() {
    if (!serveur.trim() || !email.trim() || !mdp) { setErreur('Renseignez votre adresse e-mail et votre mot de passe.'); return; }
    if (codeRequis && !code.trim()) { setErreur("Saisissez le code de votre application d'authentification."); return; }
    setCharge(true); setErreur(null);
    try { onConnecte(await connecter(serveur, email.trim(), mdp, codeRequis ? code.trim() : undefined)); }
    catch (e) {
      if (e instanceof ErreurApi && e.donnees?.code_requis) {
        // Le premier refus « code requis » n'est pas une erreur : on affiche simplement le champ
        setErreur(codeRequis ? e.message : null);
        setCodeRequis(true);
        setCode('');
      } else if (e instanceof ErreurApi && (e.statut === 404 || e.statut === 405)) {
        // Le serveur répond, mais ce n'est pas l'ERP (site web, ancien CRM, adresse incomplète)
        setErreur("Adresse du serveur incorrecte. Vérifiez-la auprès de l'administrateur.");
        setModifierServeur(true);
        setCodeRequis(false);
      } else {
        setErreur(e instanceof Error ? e.message : 'Connexion impossible.');
        if (!(e instanceof ErreurApi && e.donnees?.code_requis === false)) setCodeRequis(false);
      }
    }
    finally { setCharge(false); }
  }

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top']}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled" bounces={false}>
          <View style={{ alignItems: 'center', paddingTop: 36, paddingBottom: 28, paddingHorizontal: 24, gap: 18 }}>
            <Image source={require('../../assets/pilote-symbole.png')} style={{ width: 104, height: 104 }} accessibilityLabel="Ekenge Pilote" />
            <T accessibilityRole="header" style={{ fontFamily: P.titreFort, fontSize: 26, color: '#fff', letterSpacing: 0.5 }}>Ekenge <T style={{ fontFamily: P.titreFort, fontSize: 26, color: C.or }}>Pilote</T></T>
            <T style={{ fontFamily: P.titre, fontSize: 16, lineHeight: 23, color: '#fff', textAlign: 'center' }}>
              Protéger aujourd'hui,{'\n'}<T style={{ fontFamily: P.titre, fontSize: 16, color: C.or }}>sécuriser demain.</T>
            </T>
          </View>

          <View style={{ flexGrow: 1, backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingHorizontal: 24, paddingTop: 28, paddingBottom: 32 }}>
            <T style={{ fontFamily: P.titre, fontSize: 24, marginBottom: codeRequis ? 4 : 20 }}>{codeRequis ? 'Vérification' : 'Connexion'}</T>
            {codeRequis && <T style={{ fontSize: 14, color: C.texte2, marginBottom: 20 }}>Code à 6 chiffres ou code de secours.</T>}
            <Message texte={erreur} />

            {!codeRequis && (
              <>
                <Champ libelle="Adresse e-mail" icone="mail" placeholder="Votre adresse e-mail professionnelle" value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
                <View>
                  <Champ libelle="Mot de passe" icone="lock" placeholder="Votre mot de passe" style={{ paddingRight: 48 }} value={mdp} onChangeText={(v) => { setMdp(v); setCodeRequis(false); }} secureTextEntry={!voirMdp} autoComplete="password" textContentType="password" onSubmitEditing={valider} />
                  <Pressable onPress={() => setVoirMdp(!voirMdp)} accessibilityRole="button" accessibilityLabel={voirMdp ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                    style={{ position: 'absolute', right: 4, top: 27, width: 44, height: 46, alignItems: 'center', justifyContent: 'center' }}>
                    <Icone nom={voirMdp ? 'eye-off' : 'eye'} couleur={C.doux} />
                  </Pressable>
                </View>
              </>
            )}
            {codeRequis && (
              <Champ libelle="Code de vérification" icone="shield" placeholder="123 456" value={code} onChangeText={setCode} keyboardType="number-pad" autoFocus autoComplete="one-time-code" textContentType="oneTimeCode" onSubmitEditing={valider} />
            )}

            <View style={{ marginTop: 4 }}>
              <Bouton titre={codeRequis ? 'Valider le code' : 'Se connecter'} onPress={valider} charge={charge} />
            </View>
            {codeRequis && (
              <Pressable onPress={() => { setCodeRequis(false); setErreur(null); }} accessibilityRole="button" style={{ minHeight: 44, justifyContent: 'center', alignItems: 'center', marginTop: 6 }}>
                <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>Revenir à l'identifiant</T>
              </Pressable>
            )}

            <View style={{ marginTop: 18, padding: 14, borderRadius: 12, backgroundColor: C.fond }}>
              {modifierServeur ? (
                <Champ libelle="Adresse du serveur" icone="server" value={serveur} onChangeText={setServeur} placeholder={SERVEUR_PAR_DEFAUT} autoCapitalize="none" autoCorrect={false} keyboardType="url" />
              ) : (
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                  <View style={{ flex: 1 }}>
                    <T style={{ fontSize: 12, color: C.doux }}>Serveur</T>
                    <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }} numberOfLines={1}>{serveur}</T>
                  </View>
                  <Pressable onPress={() => setModifierServeur(true)} accessibilityRole="button" accessibilityLabel="Changer de serveur" style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 4 }}>
                    <T style={{ fontFamily: P.texteMoyen, fontSize: 14, textDecorationLine: 'underline' }}>Changer</T>
                  </Pressable>
                </View>
              )}
            </View>

            {/* La politique est publique : elle s'ouvre sur le site du serveur choisi, avant même la connexion */}
            <Pressable onPress={() => Linking.openURL(`${normaliserServeur(serveur)}/confidentialite`)} accessibilityRole="link"
              style={{ minHeight: 44, alignItems: 'center', justifyContent: 'center', marginTop: 10 }}>
              <T style={{ fontSize: 13, color: C.texte2, textDecorationLine: 'underline' }}>Politique de confidentialité</T>
            </Pressable>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
