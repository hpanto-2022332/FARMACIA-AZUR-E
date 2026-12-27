@php
    $user = auth()->user();
    $isGlobal = $user?->hasGlobalBranchAccess() ?? false;
    $activeBranchId = \App\Support\BranchContext::activeBranchId($user);
    $branches = $isGlobal
        ? \App\Models\Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name'])
        : collect();
    $currentBranch = $activeBranchId
        ? ($isGlobal ? $branches->firstWhere('id', $activeBranchId) : $user?->branch)
        : null;
@endphp

@if ($user)
    <div
        class="azur-sidebar-branch-switcher"
        x-show="$store.sidebar.isOpen"
        style="margin: 0.25rem 0 0.85rem; padding: 0.65rem; border-radius: 0.75rem; border: 1px solid rgba(56, 109, 195, 0.28); background: rgba(56, 109, 195, 0.08); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);"
    >
        <div style="font-size: 0.66rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; opacity: 0.78; margin-bottom: 0.45rem;">
            {{ $isGlobal ? 'Vista de Sucursal' : 'Sucursal Asignada' }}
        </div>

        @if ($isGlobal)
            <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.3rem;">
                <form method="POST" action="{{ route('admin.branch-context.switch') }}" style="margin: 0;">
                    @csrf
                    <input type="hidden" name="branch_id" value="">
                    <button
                        type="submit"
                        title="Ver Sumpango y Ciudad Capital juntas"
                        style="width: 100%; padding: 0.36rem 0.25rem; border-radius: 0.5rem; font-size: 0.7rem; font-weight: 700; cursor: pointer; border: 1px solid {{ $activeBranchId === null ? 'rgba(255,255,255,0.28)' : 'rgba(148,163,184,0.3)' }}; background: {{ $activeBranchId === null ? 'linear-gradient(135deg, #6258C4 0%, #386DC3 55%, #03C5CC 100%)' : 'rgba(15,23,42,0.12)' }}; color: {{ $activeBranchId === null ? '#FFFFFF' : 'inherit' }}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"
                    >
                        Ambas
                    </button>
                </form>

                @foreach ($branches as $branch)
                    @php
                        $isActive = $activeBranchId === (int) $branch->id;
                        $label = \App\Support\BranchContext::shortName($branch);
                    @endphp
                    <form method="POST" action="{{ route('admin.branch-context.switch') }}" style="margin: 0;">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                        <button
                            type="submit"
                            title="Ver solo {{ $branch->name }}"
                            style="width: 100%; padding: 0.36rem 0.2rem; border-radius: 0.5rem; font-size: 0.68rem; font-weight: 700; cursor: pointer; border: 1px solid {{ $isActive ? 'rgba(255,255,255,0.28)' : 'rgba(148,163,184,0.3)' }}; background: {{ $isActive ? 'linear-gradient(135deg, #6258C4 0%, #386DC3 55%, #03C5CC 100%)' : 'rgba(15,23,42,0.12)' }}; color: {{ $isActive ? '#FFFFFF' : 'inherit' }}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"
                        >
                            {{ $label }}
                        </button>
                    </form>
                @endforeach
            </div>

            <div style="margin-top: 0.4rem; font-size: 0.68rem; opacity: 0.8; line-height: 1.25;">
                @if ($currentBranch)
                    Mostrando solo: <strong>{{ $currentBranch->name }}</strong>
                @else
                    Mostrando: <strong>Ambas sucursales</strong>
                @endif
            </div>
        @else
            <div style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.76rem; font-weight: 700; color: #38BDF8;">
                <span>{{ $currentBranch?->name ?? 'Sin sucursal' }}</span>
            </div>
        @endif
    </div>
@endif
