<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Message de la messagerie interne, avec au besoin une pièce jointe et un lien vers une fiche de l'application. */
class Message extends Model
{
    protected $guarded = [];

    protected $casts = ['supprime_le' => 'datetime', 'fichier_taille' => 'integer'];

    // --- Relations ---
    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parent()
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    public function reponses()
    {
        return $this->hasMany(Message::class, 'parent_id')->orderBy('id');
    }

    public function estSupprime(): bool
    {
        return $this->supprime_le !== null;
    }

    public function estImage(): bool
    {
        return $this->fichier && str_starts_with((string) $this->fichier_type, 'image/');
    }

    /** Aperçu d'une ligne pour la liste des conversations et les notifications. */
    public function apercu(): string
    {
        if ($this->estSupprime()) {
            return 'Message supprimé';
        }
        $texte = trim(preg_replace('/\s+/', ' ', (string) $this->texte));
        if ($texte === '') {
            $texte = $this->fichier ? ($this->estImage() ? 'Photo' : 'Fichier : '.$this->fichier_nom) : ($this->lien_titre ? 'Fiche : '.$this->lien_titre : '');
        }

        return mb_strimwidth($texte, 0, 120, '…');
    }
}
