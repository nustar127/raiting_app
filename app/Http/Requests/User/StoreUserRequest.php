<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'login' => ['nullable', 'string', 'max:100', 'unique:users,login', 'regex:/^[a-z0-9_]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'last_name.required' => 'Фамилия обязательна.',
            'first_name.required' => 'Имя обязательно.',
            'login.unique' => 'Пользователь с таким логином уже существует.',
            'login.regex' => 'Логин может содержать только латиницу в нижнем регистре, цифры и подчёркивание.',
        ];
    }
}
