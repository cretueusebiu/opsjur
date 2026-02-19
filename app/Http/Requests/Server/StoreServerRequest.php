<?php

declare(strict_types=1);

namespace App\Http\Requests\Server;

use App\Enums\ServerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'ip_address' => ['nullable', 'ip'],
            'type' => ['required', 'string', Rule::enum(ServerType::class)],
        ];
    }
}
