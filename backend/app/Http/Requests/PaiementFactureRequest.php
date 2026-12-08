<?php

namespace App\Http\Requests;

use App\Models\Operation;
use Illuminate\Foundation\Http\FormRequest;

/** Encaissement d'une facture (web et mobile) ; le montant est lu par Erp::nombre (formats 1 500,00 / 1,500.00). */
class PaiementFactureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // droit d'écriture en trésorerie vérifié par le middleware de la route
    }

    public function rules(): array
    {
        return [
            'compte_id' => 'required|exists:comptes,id', 'montant' => 'required',
            // Le web demande la date ; sur le mobile, aujourd'hui par défaut
            'date' => 'nullable|date|before_or_equal:today',
            'mode' => 'nullable|in:'.implode(',', Operation::MODES),
        ];
    }
}
