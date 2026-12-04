<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests;

class ApprovePairingRequest extends UIRequest
{
    public protected(set) string $pin = '';

    protected array $map = [
        'pin' => 'input_pin',
    ];

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'pin' => 'required|digits:4',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.digits' => 'El PIN debe tener exactamente 4 dígitos.',
            'pin.required' => 'El PIN es obligatorio.',
        ];
    }
}
