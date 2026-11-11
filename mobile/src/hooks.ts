import { useCallback, useEffect, useState } from 'react';

/** Charge des données depuis l'API, avec état d'erreur et rechargement. */
export function useDonnees<T>(charger: () => Promise<T>, deps: any[] = []) {
  const [donnees, setDonnees] = useState<T | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(true);
  const recharger = useCallback(async () => {
    setCharge(true);
    try { setDonnees(await charger()); setErreur(null); }
    catch (e) { setErreur(e instanceof Error ? e.message : 'Erreur de chargement.'); }
    finally { setCharge(false); }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => { recharger(); }, [recharger]);
  return { donnees, erreur, charge, recharger };
}
