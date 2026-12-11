// Écran de connexion : empreinte digitale si elle est activée sur ce téléphone, sinon identifiant, mot de passe
// et code 2FA si demandé (le serveur est fixe).
import React, { useEffect, useState } from 'react';
import { Alert, Image, Linking, Pressable, View } from 'react-native';
import { KeyboardAwareScrollView } from 'react-native-keyboard-controller';
import { SafeAreaView } from 'react-native-safe-area-context';
import { connecter, ErreurApi, SERVEUR, Session } from '../api';
import { activerEmpreinte, compteEmpreinte, CompteEmpreinte, connecterAvecEmpreinte, empreinteDisponible } from '../empreinte';
import { Bouton, C, Champ, Icone, Message, P, T } from '../ui';


/** Écran de connexion ; le code 2FA est demandé seulement si le serveur l'exige. */
export default function Connexion({ onConnecte, message, emailInitial }: { onConnecte: (s: Session) => void; message?: string | null; emailInitial?: string }) {
  const [email, setEmail] = useState(emailInitial ?? '');
  const [mdp, setMdp] = useState('');
  const [voirMdp, setVoirMdp] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);
  const [code, setCode] = useState('');
  const [codeRequis, setCodeRequis] = useState(false);
  // Empreinte activée sur ce téléphone : on la propose d'emblée (le formulaire reste accessible)
  const [compte, setCompte] = useState<CompteEmpreinte | null>(null);
  const [avecMotDePasse, setAvecMotDePasse] = useState(!!emailInitial);

  useEffect(() => {
    (async () => {
      const c = (await empreinteDisponible()) ? await compteEmpreinte() : null;
      setCompte(c);
      if (c && !message) parEmpreinte();
    })();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function parEmpreinte() {
    setErreur(null); setCharge(true);
    try {
      const s = await connecterAvecEmpreinte();
      if (s) onConnecte(s);
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Connexion impossible.');
      setCompte(await compteEmpreinte()); // l'empreinte a pu être retirée (clé invalide)
    } finally { setCharge(false); }
  }

  /** Après une connexion par mot de passe : propose une fois d'activer l'empreinte sur ce téléphone. */
  async function proposerEmpreinte(s: Session) {
    // Pas d'empreinte pour un compte client (espace client)
    if (s.client || compte || !(await empreinteDisponible())) return onConnecte(s);
    Alert.alert('Connexion par empreinte', 'La prochaine fois, vous connecter avec votre empreinte plutôt qu\'avec votre mot de passe ?', [
      { text: 'Plus tard', style: 'cancel', onPress: () => onConnecte(s) },
      { text: 'Activer', onPress: async () => { await activerEmpreinte(s).catch(() => {}); onConnecte(s); } },
    ], { cancelable: false });
  }

  async function valider() {
    if (!email.trim() || !mdp) { setErreur('Renseignez votre adresse e-mail et votre mot de passe.'); return; }
    if (codeRequis && !code.trim()) { setErreur("Saisissez le code de votre application d'authentification."); return; }
    setCharge(true); setErreur(null);
    try { await proposerEmpreinte(await connecter(email.trim(), mdp, codeRequis ? code.trim() : undefined)); }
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
      <KeyboardAwareScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled" bounces={false} bottomOffset={24}>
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
            <Message texte={erreur ?? message ?? null} ton={erreur ? 'danger' : emailInitial ? 'ok' : 'alerte'} />

            {/* « Utiliser le mot de passe » : identifiant et mot de passe vides, à saisir soi-même.
                Préremplir l'adresse du compte de l'empreinte la dévoilerait à quiconque tient le téléphone. */}
            {compte && !avecMotDePasse && !codeRequis && (
              <View style={{ gap: 10, marginBottom: 8 }}>
                <Bouton titre="Se connecter avec l'empreinte" icone="unlock" onPress={parEmpreinte} charge={charge} />
                <Pressable onPress={() => { setAvecMotDePasse(true); setEmail(''); setMdp(''); setErreur(null); }} accessibilityRole="button" style={{ minHeight: 44, justifyContent: 'center', alignItems: 'center' }}>
                  <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>Utiliser le mot de passe</T>
                </Pressable>
              </View>
            )}
            {(!compte || avecMotDePasse) && !codeRequis && (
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

            {(!compte || avecMotDePasse || codeRequis) && (
              <View style={{ marginTop: 4 }}>
                <Bouton titre={codeRequis ? 'Valider le code' : 'Se connecter'} onPress={valider} charge={charge} />
              </View>
            )}
            {codeRequis && (
              <Pressable onPress={() => { setCodeRequis(false); setErreur(null); }} accessibilityRole="button" style={{ minHeight: 44, justifyContent: 'center', alignItems: 'center', marginTop: 6 }}>
                <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>Revenir à l'identifiant</T>
              </Pressable>
            )}

            {/* Clients : la réinitialisation se fait par e-mail, la page s'ouvre sur le site */}
            {!codeRequis && (!compte || avecMotDePasse) && (
              <Pressable onPress={() => Linking.openURL(`${SERVEUR}/espace-client/mot-de-passe-oublie`)} accessibilityRole="link"
                style={{ minHeight: 44, alignItems: 'center', justifyContent: 'center', marginTop: 10 }}>
                <T style={{ fontSize: 13, color: C.texte2, textDecorationLine: 'underline' }}>Client : mot de passe oublié ?</T>
              </Pressable>
            )}
            {!codeRequis && (!compte || avecMotDePasse) && (
              <T style={{ fontSize: 12, color: C.doux, textAlign: 'center' }}>Équipe : en cas d'oubli, adressez-vous à l'administrateur.</T>
            )}

            {/* La politique est publique : elle s'ouvre sur le site, avant même la connexion */}
            <Pressable onPress={() => Linking.openURL(`${SERVEUR}/confidentialite`)} accessibilityRole="link"
              style={{ minHeight: 44, alignItems: 'center', justifyContent: 'center', marginTop: 18 }}>
              <T style={{ fontSize: 13, color: C.texte2, textDecorationLine: 'underline' }}>Politique de confidentialité</T>
            </Pressable>
          </View>
      </KeyboardAwareScrollView>
    </SafeAreaView>
  );
}
