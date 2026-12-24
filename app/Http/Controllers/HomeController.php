<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Muestra la portada temporal de Farmacia AZUR-E mientras se entrega el Brand Book
     * de la Tienda en Línea (Fase 3).
     */
    public function index(): View
    {
        $branches = Cache::remember('azur_home_active_branches', 300, fn () => Branch::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get());

        return view('home', [
            'branches' => $branches,
        ]);
    }
}
