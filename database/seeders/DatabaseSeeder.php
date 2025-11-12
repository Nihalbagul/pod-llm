<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@podlms.test'],
            [
                'name' => 'Platform Admin',
                'role' => UserRole::Admin,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'instructor@podlms.test'],
            [
                'name' => 'Lead Instructor',
                'role' => UserRole::Instructor,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'student@podlms.test'],
            [
                'name' => 'Demo Student',
                'role' => UserRole::Student,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        config(['seed.admin_id' => $admin->id]);

        $this->call([
            CategorySeeder::class,
            QuestionSeeder::class,
            ExamSeeder::class,
        ]);
    }
}
