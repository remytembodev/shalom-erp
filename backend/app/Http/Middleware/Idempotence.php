<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protection contre les doublons (API mobile) : une requête d'écriture portant l'en-tête « Idempotency-Key »
 * n'est exécutée qu'une fois par utilisateur. Si la même clé revient (le téléphone n'a pas reçu la réponse
 * et renvoie sa saisie), la réponse d'origine est renvoyée sans rien enregistrer de nouveau.
 *
 * - Seules les réponses réussies (2xx) sont mémorisées : une saisie refusée ou une panne peut être retentée.
 * - Pendant le traitement, la clé est réservée : un envoi simultané reçoit 409 et sera retenté plus tard.
 */
class Idempotence
{
    public const ENTETE = 'Idempotency-Key';

    public function handle(Request $request, Closure $next): Response
    {
        $cle = (string) $request->header(self::ENTETE);
        if ($request->isMethodSafe() || $cle === '' || ! $request->user()) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9-]{8,100}$/', $cle)) {
            return response()->json(['message' => "Clé d'unicité invalide."], 422);
        }
        $userId = $request->user()->id;
        $chemin = $request->method().' '.$request->path();

        // Réserver la clé (contrainte d'unicité) ; si elle existe déjà, rejouer ou signaler un envoi en cours
        try {
            DB::table('requetes_traitees')->insert(['user_id' => $userId, 'cle' => $cle, 'chemin' => $chemin, 'created_at' => now()]);
        } catch (QueryException) {
            $deja = DB::table('requetes_traitees')->where('user_id', $userId)->where('cle', $cle)->first();
            if (! $deja) {
                return response()->json(['message' => 'Envoi en cours, réessayez dans un instant.'], 409);
            }
            if ($deja->chemin !== $chemin) {
                return response()->json(['message' => "Clé d'unicité déjà utilisée pour une autre saisie."], 422);
            }
            if ($deja->statut === null) {
                return response()->json(['message' => 'Envoi en cours, réessayez dans un instant.'], 409);
            }

            return response($deja->reponse, $deja->statut, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }

        try {
            $reponse = $next($request);
        } catch (\Throwable $e) {
            $this->liberer($userId, $cle);
            throw $e;
        }
        if ($reponse->isSuccessful()) {
            DB::table('requetes_traitees')->where('user_id', $userId)->where('cle', $cle)
                ->update(['statut' => $reponse->getStatusCode(), 'reponse' => $reponse->getContent()]);
        } else {
            $this->liberer($userId, $cle);
        }

        return $reponse;
    }

    /** Échec : la clé est libérée pour permettre un nouvel essai. */
    private function liberer(int $userId, string $cle): void
    {
        DB::table('requetes_traitees')->where('user_id', $userId)->where('cle', $cle)->whereNull('statut')->delete();
    }
}
