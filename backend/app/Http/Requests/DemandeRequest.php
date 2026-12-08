<?php

namespace App\Http\Requests;

use App\Models\Projet;
use Illuminate\Foundation\Http\FormRequest;

/** Demande de dépense : mêmes règles pour le web et le mobile, justificatif (photo ou PDF) facultatif. */
class DemandeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // droit « demandes » vérifié par le middleware de la route
    }

    public function rules(): array
    {
        return [
            'montant' => 'required', 'devise' => 'required|in:USD,CDF', 'motif' => 'required|string|max:250', 'categorie_id' => 'nullable|exists:categories,id',
            'projet_id' => 'nullable|exists:projets,id', 'poste' => 'nullable|in:'.implode(',', Projet::POSTES),
            'justificatif' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,heic,pdf',
        ];
    }
}
