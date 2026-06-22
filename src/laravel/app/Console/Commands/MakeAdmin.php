<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeAdmin extends Command
{
    protected $signature = 'make:admin {name} {--password=}';
    protected $description = 'Создать администратора';

    public function handle()
    {
        $name = $this->argument('name');
        $password = $this->option('password') ?? $this->secret('Введите пароль:');

        if (User::where('name', $name)->exists()) {
            $this->error('Пользователь с таким именем уже существует');
            return 1;
        }

        User::create([
            'name' => $name,
            'email' => $name.'@admin.local',
            'password' => Hash::make($password),
            'role' => 'admin',
            'agreed_to_privacy' => true,
        ]);

        $this->info("Администратор {$name} создан");
        return 0;
    }
}