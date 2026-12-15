<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

class EditProfile extends BaseEditProfile
{
    public static function getLabel(): string
    {
        return 'Mi Perfil y Contraseña';
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Perfil y contraseña actualizados correctamente';
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')
            ->label('Nombre completo')
            ->required()
            ->maxLength(255)
            ->autofocus();
    }

    protected function getEmailFormComponent(): Component
    {
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        return TextInput::make('email')
            ->label('Correo de acceso')
            ->email()
            ->notRegex('/[<>]/')
            ->required()
            ->maxLength(255)
            ->unique(ignoreRecord: true)
            ->disabled(! $isSuperAdmin)
            ->dehydrated($isSuperAdmin)
            ->helperText($isSuperAdmin ? null : 'Solo el Super Administrador puede modificar el correo de acceso.');
    }

    protected function getPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getPasswordFormComponent();

        return $component
            ->label('Nueva contraseña')
            ->helperText('Déjalo vacío si solo deseas cambiar tu nombre.');
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getPasswordConfirmationFormComponent();

        return $component->label('Confirmar nueva contraseña');
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getCurrentPasswordFormComponent();

        return $component
            ->label('Contraseña actual')
            ->belowContent('Por seguridad, ingresa tu contraseña actual para confirmar los cambios.');
    }
}
