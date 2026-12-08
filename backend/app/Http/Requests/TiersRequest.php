<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fiche client, prospect ou fournisseur : mêmes règles pour le web et le mobile (création et modification).
 * donnees() renvoie les champs validés et normalisés (téléphone sans espaces, e-mail en minuscules).
 */
class TiersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // l'accès à la fiche est contrôlé par TiersPolicy dans le contrôleur
    }

    public function rules(): array
    {
        return [
            // Absent sur la création mobile : une fiche saisie sur le terrain est un prospect
            'type' => 'sometimes|required|in:prospect,client,fournisseur',
            'nom' => 'required|string|max:190', 'contact' => 'nullable|string|max:190',
            'telephone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:250',
            'secteur' => 'nullable|string|max:120', 'origine' => 'nullable|string|max:120', 'commercial_id' => 'nullable|exists:users,id',
            // Conditions de paiement du client (vides = celles de l'entreprise)
            'acompte_pct' => 'nullable|numeric|min:0|max:100', 'delai_paiement_jours' => 'nullable|integer|min:0|max:365',
        ];
    }

    /** Téléphone gardé avec ses seuls chiffres et le « + », pour comparer les doublons et ouvrir WhatsApp. */
    public static function tel(?string $t): ?string
    {
        return $t ? preg_replace('/[^\d+]/', '', $t) : null;
    }

    /** Champs validés et normalisés ; seules la direction et l'administration attribuent une fiche à un commercial. */
    public function donnees(): array
    {
        $d = $this->validated();
        if (array_key_exists('telephone', $d)) {
            $d['telephone'] = self::tel($d['telephone']);
        }
        if (array_key_exists('email', $d)) {
            $d['email'] = $d['email'] !== null ? mb_strtolower($d['email']) : null;
        }
        if (! $this->user()->peut('valider')) {
            unset($d['commercial_id']);
        }

        return $d;
    }
}
