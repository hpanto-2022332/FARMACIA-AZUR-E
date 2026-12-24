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
        $branches = Cache::remember('azur_home_active_branches_v2', 300, static fn (): array => Branch::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'address', 'phone'])
            ->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => (string) $branch->code,
                'name' => (string) $branch->name,
                'address' => $branch->address ? (string) $branch->address : null,
                'phone' => $branch->phone ? (string) $branch->phone : null,
            ])
            ->all());

        return view('home', [
            'branches' => $branches,
        ]);
    }
}
