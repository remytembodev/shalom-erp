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
  | { nom: 'nouveauCourrier'; sens?: 'entrant' | 'sortant'; origine?: OrigineCourrier; tiers?: TiersCourrier }
  | { nom: 'stock' }
  | { nom: 'notifications' }
  | { nom: 'pipeline' }
  | { nom: 'prospection' }
  | { nom: 'messagerie' }
  | { nom: 'conversation'; id: number }
  | { nom: 'opportunite'; id: number }
  | { nom: 'modifierProspect'; id: number }
  | { nom: 'factures' }
  | { nom: 'facture'; id: number }
  | { nom: 'demandes' }
  | { nom: 'article'; id: number }
  | { nom: 'interventions' }
  | { nom: 'intervention'; id: number }
  | { nom: 'achats' }
  | { nom: 'commande'; id: number }
  | { nom: 'nouvelleCommande'; fournisseur?: number }
  | { nom: 'factureFournisseur'; commande: number }
  | { nom: 'reunions' }
  | { nom: 'reunion'; id: number }
  | { nom: 'planifierReunion'; immediate?: boolean; id?: number }
  | { nom: 'salleReunion'; id: number };
export type Aller = (e: Ecran) => void;
/** Courrier reçu auquel on répond (la réponse lui sera reliée et le passera en « Traité »). */
/** Prospect ou client déjà choisi quand on enregistre un courrier depuis sa fiche. */
export type TiersCourrier = { id: number; nom: string };
export type OrigineCourrier = { id: number; numero: string; objet: string; correspondant: string; tiers_id: number | null };
export type Onglet = 'accueil' | 'taches' | 'interventions' | 'prospects' | 'courrier' | 'depenses' | 'projets' | 'stock' | 'compte';
/** Écran mobile correspondant à un résultat renvoyé par le serveur (null : disponible sur le web seulement). */
export type Cible = { nom: 'tache' | 'projet' | 'prospect'; id: number } | null;
