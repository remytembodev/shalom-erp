<?php

namespace App\Http\Controllers;

use App\Support\TableauDeBord;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $r)
    {
        return view('dashboard', TableauDeBord::pour($r->user(), (string) $r->query('periode', 'mois')));
    }
}
