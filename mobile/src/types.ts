// Formes des réponses de l'API mobile (contrôleurs App\Http\Controllers\Api\*).
// Un champ ajouté côté serveur doit l'être ici : TypeScript signale alors les écrans qui l'utilisent mal.

/** Montant renvoyé par le serveur : nombre, ou chaîne décimale quand il vient tel quel de la base. */
import type { Cible } from './nav';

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
  /** Courrier envoyé : jour de départ, accusé de réception attendu ou reçu. */
  envoye_le: DateIso | null; accuse_attendu: boolean; accuse_le: DateIso | null;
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

// --- Cible d'une notification : écran de l'application (« demandes » n'a pas d'identifiant)
export type CibleNotification = { nom: string; id?: number } | null;

// --- Tableau de bord (TableauDeBord::pour)
export type CompteSolde = { id: number; nom: string; type: string; devise: string; solde: number; solde_usd: number; alerte: boolean };
export type EtapePipeline = { etape: string; nombre: number; valeur_usd: number };
export type TableauDeBord = {
  periode: string; periode_libelle: string; alertes: string[];
  tresorerie: {
    comptes: CompteSolde[]; total_usd: number; entrees_mois: number; sorties_mois: number; entrees_mois_prec: number; sorties_mois_prec: number;
    a_recouvrer_usd: number; en_retard_usd: number; nb_en_retard: number;
  } | null;
  pipeline: { etapes: EtapePipeline[]; taux_conversion: number | null; gagne_periode_usd: number; previsionnel_usd: number } | null;
  relances: { id: number; libelle: string; echeance: DateIso; retard: boolean; tiers_id: number; tiers: string }[];
  /** Programme de prospection du jour (profils qui prospectent), sinon null. */
  messages_non_lus?: number;
  reunions_ouvertes?: number;
  prospection?: { aujourdhui: { id: number; heure: string | null; type: string; cible: string; tiers_id: number | null; objectif: string | null }[]; demain: number; en_retard: number } | null;
  projets: {
    id: number; nom: string; client: string | null; avancement: number; retards: number; budget: number | null; depenses: number | null;
    devise: string; alerte_budget: string | null; fin: DateIso | null;
  }[] | null;
  nb_projets?: number;
  mes_taches: { id: number; titre: string; projet_id: number; projet: string; statut: string; echeance: DateIso | null; retard: boolean }[];
  mes_interventions: { id: number; numero: string; titre: string; client: string; statut: string; urgente: boolean; date_prevue: string | null; retard: boolean }[];
  maintenance: {
    ouvertes: number; en_retard: number; delais_depasses: number;
    contrats_fin: { id: number; reference: string; client: string; date_fin: DateIso; echu: boolean }[];
    a_facturer: { id: number; reference: string; client: string; periodes: number }[];
  } | null;
};

// --- Outils (OutilsApiController)
export type EvenementCalendrier = { jour: DateIso; type: string; texte: string; ton: string; cible: Cible };
export type Calendrier = { mois: string; libelle: string; evenements: EvenementCalendrier[] };
export type GroupeRecherche = { titre: string; resultats: { titre: string; detail: string | null; cible: Cible }[] };
export type TacheCharge = { id: number; titre: string; projet: string };
export type Charge = {
  semaines: string[];
  personnes: {
    id: number; nom: string; role: string; ouvertes: number; sans_date: number; heures_semaine: number; heures_mois: number;
    retard: TacheCharge[]; semaines: TacheCharge[][];
  }[];
};

// --- Projet et tâche (ProjetApiController)
export type TacheProjet = {
  id: number; titre: string; statut: string; priorite: string; debut: DateIso | null; depend_de: number | null; bloquee: boolean; phase: string | null;
  echeance: DateIso | null; retard: boolean; responsable: string | null; modifiable: boolean;
};
export type Jalon = { id: number; nom: string; echeance: DateIso | null; atteint: boolean };
export type Projet = {
  id: number; nom: string; client: string | null; chef: string | null; statut: string; description: string | null; debut: DateIso | null; fin: DateIso | null;
  avancement: number; taches: TacheProjet[]; jalons: Jalon[]; modifiable: boolean;
  phases?: { id: number; nom: string }[]; equipe?: { id: number; nom: string }[];
  finances?: {
    devise: string; contrat: Montant; budget: number; depenses: number; facture: number; encaisse: number; marge: number; alerte: string | null;
    couts: number; marge_prevue: number | null; marge_finale: number | null; resultat: number | null;
  };
};
export type Photo = { id: number; nom: string; image: string; auteur?: string | null; le?: string };
export type Tache = {
  id: number; titre: string; statut: string; priorite: string; projet_id: number; projet: string; phase: string | null; responsable: string | null;
  debut: DateIso | null; echeance: DateIso | null; retard: boolean; bloquee: boolean; modifiable: boolean; projet_visible: boolean;
  lieu: { client?: string; adresse?: string } | null;
  precedente: { id: number; titre: string; statut: string; ouvrable: boolean } | null;
  photos: Photo[];
  commentaires: { id: number; auteur: string; date: string; texte: string }[];
  temps: { id: number; auteur: string; date: DateIso; heures: Montant; note: string | null }[];
  heures_total: number;
};

// --- Bureau : notifications, pipeline, opportunité, facture (BureauApiController)
/** `avis` : identifiant d'un avis « Pour vous » (marqué lu quand on le touche). */
export type Notification = { groupe: string; titre: string; sous: string | null; ton: string; cible: CibleNotification; avis?: number | null; nouvelle?: boolean };
export type Opportunite = {
  id: number; titre: string; tiers: string | null; tiers_id: number; montant: Montant; devise: string; probabilite: number; etape: string;
  date_prevue: DateIso | null; commercial: string | null; motif_perte: string | null; service: string | null;
};
export type Pipeline = { etapes: (EtapePipeline & { opportunites: Opportunite[] })[]; motifs: string[] };
export type OpportuniteDetail = Opportunite & { modifiable: boolean; etapes: string[]; motifs: string[] };
export type FactureDetail = FactureResume & {
  projet: string | null; annulee: boolean;
  lignes: { designation: string; quantite: Montant; prix: Montant }[];
  paiements: { date: DateIso; montant: Montant; devise: string; compte: string; mode: string | null }[];
  encaissable: boolean; modes: string[];
};
export type ProspectDetail = TiersResume & {
  modifiable: boolean;
  opportunites: { id: number; titre: string; montant: Montant; devise: string; etape: string }[];
  interactions: { id: number; type: string; date: DateIso; compte_rendu: string; auteur: string | null; modifiable?: boolean; modifie?: boolean }[];
  relances: { id: number; libelle: string; echeance: DateIso; retard: boolean }[];
  /** Courriers reçus et envoyés, devis, factures et envois par e-mail liés à la fiche (Support\Historique). */
  documents?: {
    genre: 'courrier' | 'document'; date: DateIso; titre: string; texte: string | null; detail: string | null;
    badge: string | null; ton: 'neutre' | 'ok' | 'danger' | 'alerte' | 'marque'; courrier_id: number | null;
  }[];
};

// --- Achats : commande et référence (AchatApiController)
export type LigneCommande = {
  id: number; designation: string; article: string | null; unite: string | null; quantite: Montant; recue: Montant; reste: number; prix: Montant; montant: number;
};
export type CommandeDetail = CommandeResume & {
  fournisseur_id: number; telephone: string | null; notes: string | null; auteur: string | null;
  lignes: LigneCommande[];
  receptions: { date: DateIso; reference: string | null; par: string | null; notes: string | null; detail: string }[];
  factures: FactureFournisseurResume[];
  recu: number; facture: number; attendu: number;
  actions: { commander: boolean; receptionner: boolean; facturer: boolean; annuler: boolean };
};
export type ReferenceAchats = {
  fournisseurs: { id: number; nom: string; detail: string | null }[];
  articles: { id: number; nom: string; detail: string; prix: number }[];
  projets: { id: number; nom: string }[];
};

// --- Fiches courrier, article, intervention
export type CourrierDetail = CourrierResume & {
  tiers_id: number | null; repondable: boolean; modifiable: boolean; correspondant_libre: string | null; date_document: DateIso | null; projet_id: number | null;
  reference_externe: string | null; mode: string | null; instruction: string | null; notes: string | null; departement_id: number | null; affecte_a: number | null;
  chef_service: string | null; enregistre_par: string | null; enregistre_le: DateIso; copie_image: string | null; statuts: string[]; suivant: string | null;
  traitable: boolean; annotable: boolean; reaffectable: boolean;
  accuse_requis: boolean; accuse_par: string | null; etat_accuse: string | null; decharge: boolean; decharge_image: string | null; accusable: boolean;
  circuit: { type: string; mentions: string[]; texte: string | null; statut: string | null; service: string | null; destinataire: string | null; auteur: string | null; role: string | null; le: string }[];
  origine: { id: number; numero: string; objet: string } | null;
  reponses: { id: number; numero: string; objet: string; statut: string }[];
};
export type ArticleDetail = Article & {
  description: string | null; modifiable: boolean; couts: boolean; projets: { id: number; nom: string }[];
  mouvements: {
    date: DateIso; type: string; libelle: string; quantite: Montant; stock_apres: Montant; projet: string | null; reference: string | null;
    motif: string | null; par: string | null; valeur?: Montant;
  }[];
};
export type InterventionDetail = InterventionResume & {
  description: string | null; rapport: string | null; couverte: boolean; contrat: string | null; debut_le: string | null; terminee_le: string | null;
  client_detail: { telephone: string | null; adresse: string | null; email: string | null; contact: string | null };
  equipement_detail: { numero_serie: string | null; garantie: DateIso | null; statut: string } | null;
  signataire: string | null; signee_le: string | null; photos: Photo[]; etats_equipement: string[]; saisissable: boolean; signable: boolean;
};

// --- Programme de prospection (ProspectionApiController)
export type ActionProspection = {
  id: number; date: DateIso; heure: string | null; type: string; tiers_id: number | null; cible: string; objectif: string | null;
  statut: 'Prévue' | 'Faite' | 'Annulée'; en_retard: boolean; reports: number; compte_rendu: string | null;
};
export type JourProspection = {
  date: DateIso; libelle: string; aujourdhui: boolean; passe: boolean; actions: ActionProspection[];
  relances: { id: number; libelle: string; tiers_id: number; tiers: string | null }[];
};
type Objectif = { objectif: number; fait: number };
export type SemaineProspection = {
  debut: DateIso; fin: DateIso; titre: string; commercial: { id: number; name: string }; commerciaux: { id: number; name: string }[];
  modifiable: boolean; jours: JourProspection[]; retard: ActionProspection[]; mois: string; orientations: string | null;
  bilan: { visites: Objectif; appels: Objectif; prospects: Objectif; actions: { prevues: number; faites: number; en_retard: number } };
  types: string[]; repetitions: { valeur: string; libelle: string }[];
};

// --- Messagerie ---
export type ConversationResume = {
  id: number; type: 'annonces' | 'prive' | 'groupe' | 'client'; titre: string; non_lus: number;
  dernier: { apercu: string; auteur: string | null; date: string; genre?: 'texte' | 'vocal' | 'sondage' | 'photo' } | null;
};
export type ListeConversations = { conversations: ConversationResume[]; non_lus: number; direction: boolean };
export type MessageFiche = { titre: string; chemin: string; cible: { nom: string; id?: number } | null; web: string };
export type MessageFichier = { nom: string; taille: number | null; image: boolean; chemin: string; url: string };
export type SondageOption = { id: number; libelle: string; voix: number; pourcentage: number; mien: boolean; noms: string[] };
export type Sondage = { id: number; question: string; multiple: boolean; clos: boolean; votants: number; a_vote: boolean; peut_clore: boolean; options: SondageOption[] };
export type ReactionGroupe = { emoji: string; nombre: number; mien: boolean; noms: string[] };
export type Lecture = { lus: number; total: number; noms: string[] };
export type MessageErp = {
  id: number; auteur: string; auteur_id: number; mien: boolean; direction: boolean; date: string; texte: string | null; supprime: boolean;
  genre: 'texte' | 'vocal' | 'sondage'; duree: number | null; sondage: Sondage | null; reactions: ReactionGroupe[]; lecture: Lecture | null;
  lien: MessageFiche | null; fichier: MessageFichier | null; peut_supprimer: boolean; reponses: MessageErp[];
};
export type FilConversation = {
  conversation: { id: number; type: ConversationResume['type']; titre: string; sous_titre: string; peut_ecrire: boolean };
  messages: MessageErp[];
  reactions: string[];
};
export type FicheJointe = { titre: string; detail: string; lien: string };

// --- Réunions en ligne (audio + partage d'écran) ---
export type StatutReunion = 'À venir' | 'Ouverte' | 'Terminée' | 'Annulée';
export type ReunionResume = {
  id: number; titre: string; statut: StatutReunion; horaire: string; debut: string; duree: number;
  organisateur: { id: number; nom: string }; nb_invites: number; gere: boolean; ouverte: boolean; ouvre_a: string;
};
export type InviteReunion = { id: number; nom: string; role: string; identite: string; present: boolean };
export type ReunionDetail = ReunionResume & {
  description: string | null; date: string; heure: string; invites: InviteReunion[]; identite_organisateur: string; configuree: boolean;
};
export type ListeReunions = { prochaines: ReunionResume[]; passees: ReunionResume[]; invitables: { id: number; nom: string; role: string }[]; durees: number[] };
export type AccesReunion = { url: string; jeton: string; identite: string };
