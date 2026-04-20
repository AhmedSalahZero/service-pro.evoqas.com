<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'mahmoud.youssef@squadbcc.com'],
            [
                'name'           => 'Mahmoud Youssef',
                'password'       => Hash::make('servicepro1234'),
                'company_id'     => null,
                'is_super_admin' => true,
                'is_active'      => true,
                'job_title'      => 'Founder & Super Admin',
                'theme'          => 'dark',
            ]
        );

        $this->command->info('✅ Super Admin created: mahmoud.youssef@squadbcc.com / servicepro1234');
    }
}