// Écran de connexion : identifiant, mot de passe et code 2FA si demandé (le serveur est fixe).
import React, { useState } from 'react';
import { Image, KeyboardAvoidingView, Linking, Platform, Pressable, ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { connecter, ErreurApi, SERVEUR, Session } from '../api';
import { Bouton, C, Champ, Icone, Message, P, T } from '../ui';


/** Écran de connexion ; le code 2FA est demandé seulement si le serveur l'exige. */
export default function Connexion({ onConnecte, message }: { onConnecte: (s: Session) => void; message?: string | null }) {
  const [email, setEmail] = useState('');
  const [mdp, setMdp] = useState('');
  const [voirMdp, setVoirMdp] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);
  const [code, setCode] = useState('');
  const [codeRequis, setCodeRequis] = useState(false);

  async function valider() {
    if (!email.trim() || !mdp) { setErreur('Renseignez votre adresse e-mail et votre mot de passe.'); return; }
    if (codeRequis && !code.trim()) { setErreur("Saisissez le code de votre application d'authentification."); return; }
    setCharge(true); setErreur(null);
    try { onConnecte(await connecter(email.trim(), mdp, codeRequis ? code.trim() : undefined)); }
    catch (e) {
      if (e instanceof ErreurApi && e.donnees?.code_requis) {
        // Le premier refus « code requis » n'est pas une erreur : on affiche simplement le champ
        setErreur(codeRequis ? e.message : null);
        setCodeRequis(true);
        setCode('');
      } else if (e instanceof ErreurApi && (e.statut === 404 || e.statut === 405)) {
        // Le serveur répond, mais pas l'ERP (maintenance, mise à jour en cours)
        setErreur('Service momentanément indisponible. Réessayez plus tard.');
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
            <Message texte={erreur ?? message ?? null} ton={erreur ? 'danger' : 'alerte'} />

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

            {/* La politique est publique : elle s'ouvre sur le site, avant même la connexion */}
            <Pressable onPress={() => Linking.openURL(`${SERVEUR}/confidentialite`)} accessibilityRole="link"
              style={{ minHeight: 44, alignItems: 'center', justifyContent: 'center', marginTop: 18 }}>
              <T style={{ fontSize: 13, color: C.texte2, textDecorationLine: 'underline' }}>Politique de confidentialité</T>
            </Pressable>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
