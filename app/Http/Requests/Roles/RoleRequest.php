<?php

namespace App\Http\Requests\Roles;

use App\Services\Access\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware authorises
    }

    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'name'          => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($role?->getKey())],
            'description'   => ['nullable', 'string', 'max:255'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(app(PermissionRegistry::class)->available()))],
            'limits'        => ['nullable', 'array'],
            'limits.*'      => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
        ];
    }
}
