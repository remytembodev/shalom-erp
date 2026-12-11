// Premier écran d'un client invité : le lien reçu par e-mail ouvre l'application ici. Il choisit son mot de passe
// (et accepte la politique de confidentialité la première fois), puis se connecte. Lien expiré : il demande un
// nouveau lien, envoyé à l'adresse de son compte. Sert aussi au lien « mot de passe oublié ».
import React, { useEffect, useState } from 'react';
import { Image, Linking, Pressable, View } from 'react-native';
import { KeyboardAwareScrollView } from 'react-native-keyboard-controller';
import { SafeAreaView } from 'react-native-safe-area-context';
import { EtatInvitation, invitation, SERVEUR } from '../api';
import { Bouton, C, Champ, Chargement, Icone, Message, P, T } from '../ui';

const dateHeure = (iso: string) => new Date(iso).toLocaleString('fr-FR', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

/** onFini(email, message) : retour à la connexion, adresse préremplie. onFermer : retour à la connexion sans rien changer. */
export default function DefinirMotDePasse({ jeton, onFini, onFermer }: {
  jeton: string; onFini: (email: string, message: string) => void; onFermer: () => void;
}) {
  const [etat, setEtat] = useState<EtatInvitation | null>(null);
  const [erreurChargement, setErreurChargement] = useState<string | null>(null);
  const [mdp, setMdp] = useState('');
  const [confirme, setConfirme] = useState('');
  const [voir, setVoir] = useState(false);
  const [accepte, setAccepte] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [envoye, setEnvoye] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);

  async function charger() {
    setErreurChargement(null); setEtat(null);
    try { setEtat(await invitation.lire(jeton)); }
    catch (e) { setErreurChargement(e instanceof Error ? e.message : 'Connexion impossible.'); }
  }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(() => { charger(); }, [jeton]);

  async function valider() {
    if (!etat || etat.etat !== 'valide') return;
    if (mdp.length < 8) return setErreur('Le mot de passe doit faire au moins 8 caractères.');
    if (mdp !== confirme) return setErreur('Les deux mots de passe ne sont pas identiques.');
    if (etat.premiere && !accepte) return setErreur('Acceptez la politique de confidentialité pour activer votre compte.');
    setErreur(null); setCharge(true);
    try {
      const r = await invitation.activer(jeton, mdp, confirme, accepte);
      onFini(r.email, r.message);
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.');
      // Le lien a pu expirer pendant la saisie : on relit son état
      if ((e as { statut?: number }).statut === 410) charger();
    } finally { setCharge(false); }
  }

  async function nouveauLien() {
    setErreur(null); setCharge(true);
    try { setEnvoye((await invitation.renvoyer(jeton)).message); }
    catch (e) { setErreur(e instanceof Error ? e.message : 'Envoi impossible.'); }
    finally { setCharge(false); }
  }

  const valide = etat?.etat === 'valide' ? etat : null;
  const titre = !etat ? 'Votre espace client'
    : valide ? (valide.premiere ? 'Choisissez votre mot de passe' : 'Nouveau mot de passe')
    : etat.etat === 'expire' ? 'Lien expiré' : 'Lien plus valable';

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: C.bleu }} edges={['top']}>
      <KeyboardAwareScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled" bounces={false} bottomOffset={24}>
        <View style={{ alignItems: 'center', paddingTop: 28, paddingBottom: 24, paddingHorizontal: 24, gap: 14 }}>
          <Image source={require('../../assets/pilote-symbole.png')} style={{ width: 72, height: 72 }} accessibilityLabel="Ekenge Pilote" />
          <T style={{ fontFamily: P.titre, fontSize: 16, color: '#fff', textAlign: 'center' }}>
            {valide ? `Bienvenue${valide.premiere ? ' ' + valide.nom : ''}` : 'Espace client'}
          </T>
        </View>

        <View style={{ flexGrow: 1, backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingHorizontal: 24, paddingTop: 28, paddingBottom: 32, gap: 12 }}>
          <T accessibilityRole="header" style={{ fontFamily: P.titre, fontSize: 22 }}>{titre}</T>

          {!etat && !erreurChargement && <Chargement lignes={4} />}
          {erreurChargement && (
            <>
              <Message texte={erreurChargement} />
              <Bouton titre="Réessayer" icone="refresh-cw" onPress={charger} />
            </>
          )}

          {valide && (
            <>
              <T style={{ color: C.texte2, fontSize: 14, lineHeight: 20 }}>
                {valide.premiere ? 'Ce mot de passe protège votre espace client. ' : ''}Votre identifiant : <T style={{ fontFamily: P.texteMoyen }}>{valide.email}</T>
              </T>
              <View>
                <Champ libelle="Mot de passe (8 caractères au moins)" icone="lock" style={{ paddingRight: 48 }} value={mdp} onChangeText={setMdp}
                  secureTextEntry={!voir} autoComplete="new-password" textContentType="newPassword" autoFocus />
                <Pressable onPress={() => setVoir(!voir)} accessibilityRole="button" accessibilityLabel={voir ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                  style={{ position: 'absolute', right: 4, top: 27, width: 44, height: 46, alignItems: 'center', justifyContent: 'center' }}>
                  <Icone nom={voir ? 'eye-off' : 'eye'} couleur={C.doux} />
                </Pressable>
              </View>
              <Champ libelle="Confirmez le mot de passe" icone="lock" value={confirme} onChangeText={setConfirme} secureTextEntry={!voir}
                autoComplete="new-password" textContentType="newPassword" onSubmitEditing={valider} />
              {valide.premiere && (
                <Pressable onPress={() => setAccepte(!accepte)} accessibilityRole="checkbox" accessibilityState={{ checked: accepte }}
                  style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44 }}>
                  <View style={{ width: 24, height: 24, borderRadius: 6, borderWidth: 2, borderColor: accepte ? C.bleu : C.champ, backgroundColor: accepte ? C.bleu : '#fff', alignItems: 'center', justifyContent: 'center' }}>
                    {accepte && <Icone nom="check" taille={16} couleur="#fff" />}
                  </View>
                  <T style={{ flex: 1, fontSize: 14 }}>
                    J'ai lu la <T onPress={() => Linking.openURL(`${SERVEUR}/confidentialite`)} accessibilityRole="link" style={{ fontSize: 14, textDecorationLine: 'underline' }}>politique de confidentialité</T> et je l'accepte.
                  </T>
                </Pressable>
              )}
              <Message texte={erreur} />
              <Bouton titre={valide.premiere ? 'Activer mon espace' : 'Enregistrer'} icone="check" onPress={valider} charge={charge} />
              <T style={{ fontSize: 12, color: C.doux, textAlign: 'center' }}>Lien valable jusqu'au {dateHeure(valide.expire_le)}.</T>
            </>
          )}

          {etat?.etat === 'expire' && (
            envoye
              ? <>
                  <Message texte={envoye} ton="ok" />
                  <T style={{ color: C.texte2, fontSize: 14, lineHeight: 20 }}>Ouvrez le nouvel e-mail sur ce téléphone et touchez son bouton : vous reviendrez ici pour choisir votre mot de passe.</T>
                </>
              : <>
                  <T style={{ color: C.texte2, fontSize: 14, lineHeight: 20 }}>Pour votre sécurité, ce lien n'était valable que {etat.duree}. Demandez-en un nouveau : il part aussitôt à l'adresse e-mail de votre compte.</T>
                  <Message texte={erreur} />
                  <Bouton titre="Recevoir un nouveau lien" icone="send" onPress={nouveauLien} charge={charge} />
                </>
          )}

          {etat?.etat === 'invalide' && (
            <T style={{ color: C.texte2, fontSize: 14, lineHeight: 20 }}>Ce lien a déjà servi, ou un lien plus récent vous a été envoyé. Votre mot de passe est déjà choisi ? Connectez-vous. Sinon, utilisez le lien le plus récent ou demandez-en un à votre chef de projet.</T>
          )}

          <Pressable onPress={onFermer} accessibilityRole="button" style={{ minHeight: 44, justifyContent: 'center', alignItems: 'center', marginTop: 8 }}>
            <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>{valide ? 'Annuler' : 'Aller à la connexion'}</T>
          </Pressable>
        </View>
      </KeyboardAwareScrollView>
    </SafeAreaView>
  );
}
