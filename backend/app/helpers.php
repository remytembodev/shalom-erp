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
