<?php

use App\Support\Erp;

if (! function_exists('fmt')) {
    function fmt($montant, ?string $devise = null): string
    {
        return Erp::fmt($montant, $devise);
    }
}
if (! function_exists('jour')) {
    function jour($date): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '—';
    }
}
