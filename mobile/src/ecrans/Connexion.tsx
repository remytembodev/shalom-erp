import React, { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Text, View } from 'react-native';
import { connecter, dernierServeur, ErreurApi, Session } from '../api';
import { Bouton, C, Carte, Champ, Message, Note } from '../ui';

export default function Connexion({ onConnecte }: { onConnecte: (s: Session) => void }) {
  const [serveur, setServeur] = useState('');
  const [email, setEmail] = useState('');
  const [mdp, setMdp] = useState('');
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);
  const [code, setCode] = useState('');
  const [codeRequis, setCodeRequis] = useState(false);

  useEffect(() => { dernierServeur().then((s) => s && setServeur(s)); }, []);

  async function valider() {
    if (!serveur.trim() || !email.trim() || !mdp) { setErreur('Renseignez les trois champs.'); return; }
    if (codeRequis && !code.trim()) { setErreur('Saisissez le code de votre application d\'authentification.'); return; }
    setCharge(true); setErreur(null);
    try { onConnecte(await connecter(serveur, email.trim(), mdp, codeRequis ? code.trim() : undefined)); }
    catch (e) {
      if (e instanceof ErreurApi && e.donnees?.code_requis) {
        // Le premier refus « code requis » n'est pas une erreur : on affiche simplement le champ
        setErreur(codeRequis ? e.message : null);
        setCodeRequis(true);
        setCode('');
      } else {
        setErreur(e instanceof Error ? e.message : 'Connexion impossible.');
        if (!(e instanceof ErreurApi && e.donnees?.code_requis === false)) setCodeRequis(false);
      }
    }
    finally { setCharge(false); }
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: C.marqueFonce }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ flexGrow: 1, justifyContent: 'center', padding: 20 }} keyboardShouldPersistTaps="handled">
        <Text style={{ color: '#fff', fontSize: 24, fontWeight: '700' }}>Shalom Ekenge Services</Text>
        <Text style={{ color: '#a9c9c1', marginBottom: 20 }}>Prospects, dépenses et projets sur le terrain</Text>
        <Carte>
          <Message texte={erreur} />
          <Champ libelle="Adresse du serveur" value={serveur} onChangeText={setServeur} placeholder="erp.votre-entreprise.com" autoCapitalize="none" autoCorrect={false} keyboardType="url" />
          <Champ libelle="Adresse e-mail" value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" />
          <Champ libelle="Mot de passe" value={mdp} onChangeText={(v) => { setMdp(v); setCodeRequis(false); }} secureTextEntry onSubmitEditing={valider} />
          {codeRequis && (
            <>
              <Message ton="alerte" texte="Saisissez le code à 6 chiffres affiché dans votre application d'authentification (ou un code de secours)." />
              <Champ libelle="Code de vérification" value={code} onChangeText={setCode} keyboardType="number-pad" autoFocus autoComplete="one-time-code" textContentType="oneTimeCode" onSubmitEditing={valider} />
            </>
          )}
          <Bouton titre={codeRequis ? 'Valider le code' : 'Se connecter'} onPress={valider} charge={charge} />
          <View style={{ height: 10 }} />
          <Note>L'adresse du serveur est celle que vous utilisez dans le navigateur pour ouvrir l'ERP.</Note>
        </Carte>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
