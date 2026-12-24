<x-filament-widgets::widget>
    <x-filament::section class="azur-dashboard-mirror">
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
            <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                {{-- Avatar con iniciales del empleado usando el degradado corporativo AZUR-E --}}
                <div style="width: 48px; height: 48px; border-radius: 9999px; background: linear-gradient(135deg, #6457C3 0%, #386DC3 48%, #07C7CC 100%); color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1rem; flex-shrink: 0; box-shadow: 0 4px 12px rgba(56, 109, 195, 0.25);">
                    {{ $initials }}
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                        <span style="font-size: 1.05rem; font-weight: 700;">
                            Bienvenido, {{ $user?->name }}
                        </span>
                        <x-filament::badge color="success">
                            {{ $user?->is_active ? 'Cuenta activa' : 'Inactiva' }}
                        </x-filament::badge>
                    </div>

                    <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; font-size: 0.82rem; opacity: 0.85;">
                        <span>{{ $user?->email }}</span>
                        <span>•</span>
                        <x-filament::badge color="info">{{ $roleLabel }}</x-filament::badge>
                        <x-filament::badge color="warning">{{ $branchLabel }}</x-filament::badge>
                    </div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
                <x-filament::button
                    tag="a"
                    href="{{ $posUrl }}"
                    color="primary"
                    size="sm"
                >
                    Ir a Caja (POS)
                </x-filament::button>

                @if ($profileUrl)
                    <x-filament::button
                        tag="a"
                        href="{{ $profileUrl }}"
                        color="info"
                        size="sm"
                    >
                        Mi perfil / Contraseña
                    </x-filament::button>
                @endif

                <form action="{{ $logoutUrl }}" method="post" style="margin: 0;">
                    @csrf
                    <x-filament::button
                        type="submit"
                        color="gray"
                        size="sm"
                    >
                        Cerrar sesión
                    </x-filament::button>
                </form>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
