<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('создаёт пользователя с паролем, введённым скрыто', function () {
    $this->artisan('user:create', ['email' => 'Ivanov@Example.com', '--name' => 'Иванов'])
        ->expectsQuestion('Пароль', 'secret-pass-123')
        ->expectsQuestion('Повторите пароль', 'secret-pass-123')
        ->expectsOutputToContain('Пользователь ivanov@example.com создан')
        ->assertSuccessful();

    $user = User::where('email', 'ivanov@example.com')->firstOrFail();

    expect($user->name)->toBe('Иванов')
        ->and(Hash::check('secret-pass-123', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('генерирует пароль и выводит его один раз', function () {
    $this->artisan('user:create', ['email' => 'gen@example.com', '--generate' => true])
        ->expectsOutputToContain('Пароль:')
        ->assertSuccessful();

    expect(User::where('email', 'gen@example.com')->exists())->toBeTrue();
});

it('не создаёт пользователя при несовпадении паролей', function () {
    $this->artisan('user:create', ['email' => 'x@example.com'])
        ->expectsQuestion('Пароль', 'secret-pass-123')
        ->expectsQuestion('Повторите пароль', 'other-pass-123')
        ->expectsOutputToContain('Пароли не совпадают')
        ->assertFailed();

    expect(User::where('email', 'x@example.com')->exists())->toBeFalse();
});

it('не создаёт дубликат email', function () {
    User::factory()->create(['email' => 'dup@example.com']);

    $this->artisan('user:create', ['email' => 'dup@example.com', '--generate' => true])
        ->expectsOutputToContain('уже существует')
        ->assertFailed();

    expect(User::where('email', 'dup@example.com')->count())->toBe(1);
});

it('отклоняет некорректный email', function () {
    $this->artisan('user:create', ['email' => 'not-an-email', '--generate' => true])
        ->assertFailed();
});

it('сидер создаёт тестового пользователя и печатает его пароль', function () {
    $this->artisan('db:seed')
        ->expectsOutputToContain('Пароль тестового пользователя')
        ->assertSuccessful();

    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();
});
