<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('admin:create')]
#[Description('Crée un compte administrateur, par exemple le premier sur le serveur de production.')]
class CreateAdministrator extends Command
{
    /**
     * Demande le nom, l'e-mail et le mot de passe, puis crée un administrateur actif.
     *
     * Le mot de passe est saisi sans s'afficher et suit la même règle que dans l'application.
     */
    public function handle(): int
    {
        $attributes = [
            'name' => (string) $this->ask('Nom'),
            'email' => (string) $this->ask('E-mail'),
            'password' => (string) $this->secret('Mot de passe (8 caractères au moins, avec une lettre et un chiffre)'),
            'password_confirmation' => (string) $this->secret('Confirmez le mot de passe'),
        ];

        $validator = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Le nom est obligatoire.',
            'name.max' => 'Le nom ne peut pas dépasser 255 caractères.',
            'email.required' => 'L’adresse e-mail est obligatoire.',
            'email.email' => 'L’adresse e-mail est invalide.',
            'email.max' => 'L’adresse e-mail ne peut pas dépasser 255 caractères.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.max' => 'Le mot de passe ne peut pas dépasser 255 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'password.password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
            'password.password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $administrator = User::query()->create([
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'password' => $attributes['password'],
            'role' => 'admin',
            'actif' => true,
        ]);

        $this->info('Administrateur créé : '.$administrator->email.'.');

        return self::SUCCESS;
    }
}
