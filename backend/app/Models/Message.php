<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Message de la messagerie interne, avec au besoin une pièce jointe et un lien vers une fiche de l'application. */
class Message extends Model
{
    protected $guarded = [];

    protected $casts = ['supprime_le' => 'datetime', 'fichier_taille' => 'integer', 'duree' => 'integer'];

    // --- Relations ---
    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Contact client qui a écrit le message (conversation « client » d'un projet). */
    public function compteClient()
    {
        return $this->belongsTo(CompteClient::class);
    }

    /** Nom de l'auteur : un collègue, ou le client (« Jean Kabila · client »). */
    public function auteurNom(): string
    {
        if ($this->compte_client_id) {
            return ($this->compteClient?->name ?? 'Client').' · client';
        }

        return $this->user?->name ?? 'Ancien utilisateur';
    }

    public function parent()
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    public function reponses()
    {
        return $this->hasMany(Message::class, 'parent_id')->orderBy('id');
    }

    public function sondage()
    {
        return $this->hasOne(Sondage::class);
    }

    public function reactions()
    {
        return $this->hasMany(MessageReaction::class)->orderBy('id');
    }

    /** Message retiré : il reste dans le fil sous la forme « message supprimé », sans son contenu. */
    public function estSupprime(): bool
    {
        return $this->supprime_le !== null;
    }

    /** La pièce jointe est une image (affichée en aperçu). */
    public function estImage(): bool
    {
        return $this->fichier && str_starts_with((string) $this->fichier_type, 'image/');
    }

    /** Message vocal enregistré depuis le micro. */
    public function estVocal(): bool
    {
        return $this->genre === 'vocal' && $this->fichier;
    }

    /** « 1:05 » */
    public function dureeLisible(): string
    {
        $d = (int) $this->duree;

        return intdiv($d, 60).':'.str_pad((string) ($d % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Aperçu d'une ligne pour la liste des conversations et les notifications. */
    public function apercu(): string
    {
        if ($this->estSupprime()) {
            return 'Message supprimé';
        }
        $texte = trim(preg_replace('/\s+/', ' ', (string) $this->texte));
        if ($this->genre === 'sondage') {
            $texte = 'Sondage : '.($this->sondage?->question ?? '');
        } elseif ($this->genre === 'vocal' && $texte === '') {
            $texte = 'Message vocal'.($this->duree ? ' ('.$this->dureeLisible().')' : '');
        }
        if ($texte === '') {
            $texte = $this->fichier ? ($this->estImage() ? 'Photo' : 'Fichier : '.$this->fichier_nom) : ($this->lien_titre ? 'Fiche : '.$this->lien_titre : '');
        }

        return mb_strimwidth($texte, 0, 120, '…');
    }
}
