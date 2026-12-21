<?php

// Только правила, которые встречаются в приложении; остальное берётся из английского (fallback_locale).
return [
    'between' => [
        'numeric' => 'Поле «:attribute» должно быть от :min до :max.',
    ],
    'confirmed' => 'Значения поля «:attribute» не совпадают.',
    'current_password' => 'Неверный текущий пароль.',
    'email' => 'Поле «:attribute» должно быть корректным email.',
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'lowercase' => 'Поле «:attribute» должно быть в нижнем регистре.',
    'max' => [
        'numeric' => 'Поле «:attribute» должно быть не больше :max.',
        'string' => 'Поле «:attribute» должно содержать не больше :max символов.',
    ],
    'min' => [
        'numeric' => 'Поле «:attribute» должно быть не меньше :min.',
        'string' => 'Поле «:attribute» должно содержать не меньше :min символов.',
    ],
    'numeric' => 'Поле «:attribute» должно быть числом.',
    'password' => [
        'letters' => 'Поле «:attribute» должно содержать хотя бы одну букву.',
        'mixed' => 'Поле «:attribute» должно содержать строчные и заглавные буквы.',
        'numbers' => 'Поле «:attribute» должно содержать хотя бы одну цифру.',
        'symbols' => 'Поле «:attribute» должно содержать хотя бы один спецсимвол.',
        'uncompromised' => 'Этот пароль встречался в утечках данных. Выберите другой.',
    ],
    'required' => 'Заполните поле «:attribute».',
    'string' => 'Поле «:attribute» должно быть строкой.',
    'unique' => 'Такое значение поля «:attribute» уже занято.',

    'attributes' => [
        'current_password' => 'Текущий пароль',
        'email' => 'Email',
        'name' => 'Имя',
        'password' => 'Пароль',
    ],
];
