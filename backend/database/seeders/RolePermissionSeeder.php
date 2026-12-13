<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'buses.view', 'display_name' => 'View Buses', 'group' => 'fleet'],
            ['name' => 'buses.manage', 'display_name' => 'Manage Buses', 'group' => 'fleet'],
            ['name' => 'routes.view', 'display_name' => 'View Routes', 'group' => 'network'],
            ['name' => 'routes.manage', 'display_name' => 'Manage Routes & Stops', 'group' => 'network'],
            ['name' => 'schedules.manage', 'display_name' => 'Manage Schedules & Trips', 'group' => 'network'],
            ['name' => 'gps.contribute', 'display_name' => 'Contribute Live GPS', 'group' => 'gps'],
            ['name' => 'gps.monitor', 'display_name' => 'Monitor GPS Quality & Abuse', 'group' => 'gps'],
            ['name' => 'announcements.manage', 'display_name' => 'Publish Announcements', 'group' => 'comms'],
            ['name' => 'community.participate', 'display_name' => 'Use Chat, Reports & Lost/Found', 'group' => 'community'],
            ['name' => 'community.moderate', 'display_name' => 'Moderate Chat & Reports', 'group' => 'community'],
            ['name' => 'users.manage', 'display_name' => 'Manage Users & Roles', 'group' => 'admin'],
            ['name' => 'analytics.view', 'display_name' => 'View Analytics & Export Reports', 'group' => 'admin'],
        ];

        $permMap = [];
        foreach ($permissions as $perm) {
            $record = Permission::updateOrCreate(['name' => $perm['name']], $perm);
            $permMap[$perm['name']] = $record->id;
        }

        $roles = [
            'student' => [
                'display_name' => 'Student',
                'description' => 'DIU student able to track buses, contribute GPS, and join community rooms.',
                'permissions' => ['buses.view', 'routes.view', 'gps.contribute', 'community.participate'],
            ],
            'teacher' => [
                'display_name' => 'Teacher',
                'description' => 'DIU faculty member using university transport.',
                'permissions' => ['buses.view', 'routes.view', 'gps.contribute', 'community.participate'],
            ],
            'staff' => [
                'display_name' => 'University Staff',
                'description' => 'DIU administrative and support staff.',
                'permissions' => ['buses.view', 'routes.view', 'gps.contribute', 'community.participate'],
            ],
            'passenger' => [
                'display_name' => 'Bus Passenger',
                'description' => 'Registered passenger on DIU bus services.',
                'permissions' => ['buses.view', 'routes.view', 'gps.contribute', 'community.participate'],
            ],
            'transport_admin' => [
                'display_name' => 'Transport Administrator',
                'description' => 'Manages buses, routes, schedules, trips, GPS monitoring, and notices.',
                'permissions' => [
                    'buses.view', 'buses.manage', 'routes.view', 'routes.manage',
                    'schedules.manage', 'gps.contribute', 'gps.monitor',
                    'announcements.manage', 'community.participate', 'community.moderate',
                    'analytics.view',
                ],
            ],
            'super_admin' => [
                'display_name' => 'Super Administrator',
                'description' => 'Full platform governance, role assignment, and security oversight.',
                'permissions' => array_keys($permMap),
            ],
        ];

        foreach ($roles as $name => $config) {
            $role = Role::updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $config['display_name'],
                    'description' => $config['description'],
                ]
            );
            $role->permissions()->sync(
                array_map(fn ($p) => $permMap[$p], $config['permissions'])
            );
        }
    }
}
