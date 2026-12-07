<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'super-admin' => 'Super Admin',
            'president' => 'President',
            'vice-president' => 'Vice President',
            'general-secretary' => 'General Secretary',
            'treasurer' => 'Treasurer',
            'collection-officer' => 'Collection Officer',
            'investment-manager' => 'Investment Manager',
            'executive-member' => 'Executive Member',
            'auditor' => 'Auditor',
            'member' => 'Member',
        ] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
