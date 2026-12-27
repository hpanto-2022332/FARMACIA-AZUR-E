<?php

namespace App\Http\Controllers;

use App\Support\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchContextController extends Controller
{
    /**
     * Cambia la sucursal visualizada en todo el panel (Ambas, Sumpango o La Capital).
     */
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user || ! $user->hasGlobalBranchAccess()) {
            abort(403, 'No tienes permiso para cambiar de sucursal.');
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $branchId = isset($validated['branch_id']) && $validated['branch_id'] !== ''
            ? (int) $validated['branch_id']
            : null;

        BranchContext::set($branchId, $user);

        return redirect()->back(fallback: url('/admin'));
    }
}
