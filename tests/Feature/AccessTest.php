<?php

use App\Models\User;

it('перенаправляет гостя с главной на вход', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('перенаправляет гостя со списка анализов на вход', function () {
    $this->get(route('analyses.index'))->assertRedirect(route('login'));
});

it('открывает страницу входа', function () {
    $this->get(route('login'))->assertOk();
});

it('после входа ведёт на список анализов', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('analyses.index', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('с главной ведёт авторизованного на список анализов', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertRedirect(route('analyses.index'));
});

it('не даёт открыть закрытые функции шаблона', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    'регистрация' => '/register',
    'сброс пароля' => '/forgot-password',
    'новый пароль' => '/reset-password/token',
    'подтверждение email' => '/email/verify',
    '2FA' => '/two-factor-challenge',
    'панель' => '/dashboard',
]);

it('не принимает регистрацию через POST', function () {
    $this->post('/register', [
        'name' => 'Test',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
});
