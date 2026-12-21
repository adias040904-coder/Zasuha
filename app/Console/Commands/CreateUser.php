<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('user:create {email : Email для входа} {--name= : Имя (по умолчанию — часть email до @)} {--generate : Сгенерировать пароль и вывести его}')]
#[Description('Создать пользователя сервиса (открытой регистрации нет)')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) ($this->option('name') ?: Str::before($email, '@')));

        $validator = Validator::make(
            ['email' => $email, 'name' => $name],
            ['email' => ['required', 'email', 'max:255'], 'name' => ['required', 'string', 'max:255']],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("Пользователь {$email} уже существует.");

            return self::FAILURE;
        }

        if ($this->option('generate')) {
            $password = Str::password(16);
        } else {
            $password = (string) $this->secret('Пароль');

            if ((string) $this->secret('Повторите пароль') !== $password) {
                $this->error('Пароли не совпадают.');

                return self::FAILURE;
            }

            if (mb_strlen($password) < 8) {
                $this->error('Пароль должен быть не короче 8 символов.');

                return self::FAILURE;
            }
        }

        User::forceCreate([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $this->info("Пользователь {$email} создан.");

        if ($this->option('generate')) {
            $this->warn("Пароль: {$password}");
            $this->line('Сохраните его сейчас — повторно он не показывается.');
        }

        return self::SUCCESS;
    }
}
