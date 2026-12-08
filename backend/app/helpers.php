<?php

use App\Support\Erp;
use Illuminate\Support\Carbon;

if (! function_exists('fmt')) {
    function fmt($montant, ?string $devise = null): string
    {
        return Erp::fmt($montant, $devise);
    }
}
if (! function_exists('jour')) {
    function jour($date): string
    {
        return $date ? Carbon::parse($date)->format('d/m/Y') : '—';
    }
}
if (! function_exists('pluriel')) {
    /** « 3 tâches en retard », « 1 tâche en retard » : chaque « (s) » du texte s'accorde avec le nombre. */
    function pluriel(int|float $n, string $texte): string
    {
        return Erp::pluriel($n, $texte);
    }
}
