<?php

namespace App\Http\Requests\Api;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    /**
     * Autorise la modification, dont l'accès est limité aux administrateurs par les routes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide les champs présents et ignore ce compte dans la règle d'unicité de l'e-mail.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'password' => ['sometimes', 'required', 'string', Password::defaults(), 'max:255', 'confirmed'],
            'role' => ['sometimes', 'required', 'string', Rule::in(User::ROLES)],
            'actif' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * Retourne les champs validés avec l'état du compte converti en booléen.
     *
     * @return array{name?: string, email?: string, password?: string, role?: string, actif?: bool}
     */
    public function userAttributes(): array
    {
        $attributes = $this->safe()->except('password_confirmation');

        if (array_key_exists('actif', $attributes)) {
            $attributes['actif'] = $this->boolean('actif');
        }

        return $attributes;
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom est obligatoire.',
            'name.string' => 'Le nom doit être une chaîne de caractères.',
            'name.max' => 'Le nom ne peut pas dépasser 255 caractères.',
            'email.required' => 'L’adresse e-mail est obligatoire.',
            'email.email' => 'L’adresse e-mail doit être valide.',
            'email.max' => 'L’adresse e-mail ne peut pas dépasser 255 caractères.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.string' => 'Le mot de passe doit être une chaîne de caractères.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.max' => 'Le mot de passe ne peut pas dépasser 255 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'password.password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
            'password.password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
            'role.required' => 'Le rôle est obligatoire.',
            'role.string' => 'Le rôle doit être une chaîne de caractères.',
            'role.in' => 'Le rôle doit être admin, serveur, cuisinier ou caissier.',
            'actif.required' => 'L’état du compte est obligatoire.',
            'actif.boolean' => 'L’état du compte doit être un booléen.',
        ];
    }
}
