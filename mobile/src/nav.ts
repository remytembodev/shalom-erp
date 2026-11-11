// Navigation minimale : des onglets et une pile d'écrans de détail
export type Ecran =
  | { nom: 'prospect'; id: number }
  | { nom: 'nouveauProspect' }
  | { nom: 'projet'; id: number }
  | { nom: 'nouvelleDemande' };
export type Aller = (e: Ecran) => void;
export type Onglet = 'accueil' | 'prospects' | 'depenses' | 'projets' | 'compte';
