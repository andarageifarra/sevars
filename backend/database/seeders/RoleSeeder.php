<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * The only three roles in SEVARS. Never add others here.
     */
    public function run(): void
    {
        $roles = [
            [
                'slug' => Role::ADMIN,
                'name' => 'Admin',
                'description' => 'System administrator: manages users, approvals, and system configuration.',
            ],
            [
                'slug' => Role::STAF_TU,
                'name' => 'Staf TU',
                'description' => 'Tata Usaha staff: handles letters, dispositions, and archives.',
            ],
            [
                'slug' => Role::KEPALA_SEKOLAH,
                'name' => 'Kepala Sekolah',
                'description' => 'School principal: reviews and approves outgoing letters.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['slug' => $role['slug']], $role);
        }
    }
}
