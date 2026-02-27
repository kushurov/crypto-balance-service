<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id'  => ['required', 'integer', 'exists:users,id'],
            'currency' => ['required', 'string', 'max:10'],
            'amount'   => ['required', 'numeric', 'gt:0'],
            'tx_hash'  => ['required', 'string', 'max:255'],
            'address'  => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required'  => 'Поле user_id обязательно для заполнения',
            'user_id.integer'   => 'Поле user_id должно быть целым числом',
            'user_id.exists'    => 'Пользователь с таким ID не найден',
            'currency.required' => 'Поле currency обязательно для заполнения',
            'currency.string'   => 'Поле currency должно быть строкой',
            'currency.max'      => 'Поле currency должно быть меньше 10 символов',
            'amount.required'   => 'Поле amount обязательно для заполнения',
            'amount.numeric'    => 'Поле amount должно быть числом',
            'amount.gt'         => 'Поле amount должно быть больше 0',
            'tx_hash.required'  => 'Поле tx_hash обязательно для заполнения',
            'tx_hash.string'    => 'Поле tx_hash должно быть строкой',
            'tx_hash.max'       => 'Поле tx_hash должно быть меньше 255 символов',
            'address.required'  => 'Поле address обязательно для заполнения',
            'address.string'    => 'Поле address должно быть строкой',
            'address.max'       => 'Поле address должно быть меньше 255 символов',
        ];
    }
}
