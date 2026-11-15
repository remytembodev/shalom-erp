// Navigation minimale : des onglets et une pile d'écrans de détail
export type Ecran =
  | { nom: 'prospect'; id: number }
  | { nom: 'nouveauProspect' }
  | { nom: 'projet'; id: number }
  | { nom: 'tache'; id: number }
  | { nom: 'gantt'; id: number }
  | { nom: 'calendrier' }
  | { nom: 'recherche' }
  | { nom: 'charge' }
  | { nom: 'nouvelleDemande' }
  | { nom: 'courriers' }
  | { nom: 'courrier'; id: number }
  | { nom: 'nouveauCourrier' }
  | { nom: 'stock' }
  | { nom: 'article'; id: number };
export type Aller = (e: Ecran) => void;
export type Onglet = 'accueil' | 'prospects' | 'courrier' | 'depenses' | 'projets' | 'stock' | 'compte';
/** Écran mobile correspondant à un résultat renvoyé par le serveur (null : disponible sur le web seulement). */
export type Cible = { nom: 'tache' | 'projet' | 'prospect'; id: number } | null;
