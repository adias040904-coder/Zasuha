<?php

use App\Models\User;

it('сообщает о неверном пароле по-русски', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'Неверный email или пароль.']);
});

it('сообщает о коротком новом пароле по-русски', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors(['password' => 'Поле «Новый пароль» должно содержать не меньше 8 символов.']);
});

it('сообщает о неверном текущем пароле по-русски', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'not-my-password',
            'password' => 'new-long-password',
            'password_confirmation' => 'new-long-password',
        ])
        ->assertSessionHasErrors(['current_password' => 'Неверный текущий пароль.']);
});

it('сообщает об обновлении профиля по-русски', function () {
    expect(__('Profile updated.'))->toBe('Профиль сохранён.');
});

it('на входе называет поле просто «Пароль»', function () {
    $this->post(route('login.store'), ['email' => 'someone@example.com', 'password' => ''])
        ->assertSessionHasErrors(['password' => 'Заполните поле «Пароль».']);
});
