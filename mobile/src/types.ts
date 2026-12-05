// Formes des réponses de l'API mobile (contrôleurs App\Http\Controllers\Api\*).
// Un champ ajouté côté serveur doit l'être ici : TypeScript signale alors les écrans qui l'utilisent mal.

/** Montant renvoyé par le serveur : nombre, ou chaîne décimale quand il vient tel quel de la base. */
export type Montant = number | string;
/** Date au format AAAA-MM-JJ (ou AAAA-MM-JJ HH:MM pour un rendez-vous). */
export type DateIso = string;
export type MontantDevise = { devise: string; montant: number };

// --- Session et références (SessionApiController)
export type Reference = {
  origines: string[]; types_interaction: string[]; postes: string[]; devises: string[]; statuts_tache: string[]; seuil_validation_usd: number;
  categories: { id: number; nom: string }[];
  projets: { id: number; nom: string }[];
  courrier: {
    types: string[]; modes: string[]; mentions: string[];
    services: { id: number; nom: string; chef: string | null; personnes: { id: number; nom: string }[] }[];
  } | null;
};

// --- Prospects (ProspectApiController)
export type TiersResume = {
  id: number; type: 'prospect' | 'client' | 'fournisseur'; nom: string; contact: string | null; telephone: string | null; email: string | null;
  adresse: string | null; secteur: string | null; origine: string | null; commercial: string | null;
};

// --- Demandes de dépense (DemandeApiController)
export type Demande = {
  id: number; date: DateIso; montant: Montant; devise: string; motif: string; statut: string; projet: string | null; demandeur: string | null;
  justificatif: boolean; motif_rejet: string | null; validable: boolean; decaissable: boolean; refus_decaissement: string | null;
};
export type CompteTresorerie = { id: number; nom: string; devise: string; solde: number };

// --- Projets et tâches (ProjetApiController)
export type ProjetResume = { id: number; nom: string; client: string | null; statut: string; avancement: number; retards: number; fin: DateIso | null };
export type TacheResume = {
  id: number; titre: string; statut: string; priorite: string; projet: string; lieu: string | null; echeance: DateIso | null;
  retard: boolean; bloquee: boolean; photos: number;
};
export type MesTaches = { vue: string; nb_ouvertes: number; groupes: { titre: string; reste: number; taches: TacheResume[] }[] };

// --- Courrier (CourrierApiController)
export type CourrierResume = {
  id: number; numero: string; sens: 'entrant' | 'sortant'; date: DateIso; objet: string; correspondant: string; type: string; priorite: string;
  statut: string; confidentiel: boolean; echeance: DateIso | null; retard: boolean; en_attente: boolean; responsable: string | null;
  service: string | null; copie: boolean; nb_reponses: number;
};
export type ListeCourriers = { courriers: CourrierResume[]; vues: { cle: string; libelle: string }[] };

// --- Stock (StockApiController)
export type Article = {
  id: number; reference: string | null; nom: string; categorie: string | null; unite: string; quantite: Montant; seuil: Montant;
  alerte: boolean; rupture: boolean; emplacement: string | null; cmp?: number; valeur?: number;
};
export type ListeStock = { articles: Article[]; couts: boolean };

// --- Maintenance (InterventionApiController)
export type InterventionResume = {
  id: number; numero: string; type: string; titre: string; client: string; statut: string; priorite: string; date_prevue: string | null;
  retard: boolean; delai_depasse: boolean; technicien: string | null; equipement: string | null; signee: boolean;
};

// --- Bureau : factures clients, notifications (BureauApiController)
export type FactureResume = {
  id: number; numero: string; client: string | null; date: DateIso; echeance: DateIso | null; total: Montant; paye: number; reste: number;
  devise: string; statut: string; retard: boolean;
};

// --- Achats (AchatApiController)
export type CommandeResume = {
  id: number; numero: string; fournisseur: string; date: DateIso; livraison_prevue: DateIso | null; statut: string; retard: boolean;
  total: Montant; devise: string; projet: string | null;
};
export type ListeAchats = {
  chiffres: { a_recevoir: number; en_retard: number; a_payer: MontantDevise[]; factures_retard: number };
  commandes: CommandeResume[]; modifiable: boolean;
};
export type FactureFournisseurResume = {
  id: number; numero: string; fournisseur: string; commande: string | null; commande_id: number | null; date: DateIso; echeance: DateIso;
  montant: Montant; devise: string; etat: string; motif_ecart: string | null; libelle: string | null;
};
export type Fournisseur = {
  id: number; nom: string; contact: string | null; telephone: string | null; email: string | null; secteur: string | null; adresse: string | null;
  en_cours: number; a_payer: MontantDevise[];
};
