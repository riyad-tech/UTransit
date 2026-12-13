<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Bus;
use App\Models\Conversation;
use App\Models\LiveBusPosition;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\Stop;
use App\Models\Student;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds clearly labeled [DEMO] data for development and evaluation.
 * Never represents real DIU operational buses, schedules, or live GPS positions.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Demo Users across roles
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@demo.utransit.edu'],
            [
                'name' => '[DEMO] Super Admin',
                'password' => 'DemoPass123!',
                'phone' => '+8801700000001',
                'status' => 'active',
                'is_verified' => true,
                'last_active_at' => now(),
            ]
        );
        $superAdmin->assignRole('super_admin');

        $transportAdmin = User::updateOrCreate(
            ['email' => 'admin@demo.utransit.edu'],
            [
                'name' => '[DEMO] Transport Admin',
                'password' => 'DemoPass123!',
                'phone' => '+8801700000002',
                'status' => 'active',
                'is_verified' => true,
                'last_active_at' => now(),
            ]
        );
        $transportAdmin->assignRole('transport_admin');

        $studentUser = User::updateOrCreate(
            ['email' => 'student@demo.utransit.edu'],
            [
                'name' => '[DEMO] Rafiqul Islam',
                'password' => 'DemoPass123!',
                'phone' => '+8801700000003',
                'status' => 'active',
                'is_verified' => true,
                'last_active_at' => now(),
            ]
        );
        $studentUser->assignRole('student');

        Student::updateOrCreate(
            ['user_id' => $studentUser->id],
            [
                'student_id_number' => 'DEMO-221-15-0001',
                'department' => 'Computer Science & Engineering',
                'batch' => 'DEMO-61',
                'campus' => 'Daffodil Smart City (DSC)',
                'gps_contribution_opt_in' => false,
                'trust_score' => 82.0,
            ]
        );

        // 2. Demo Stops (Dhaka -> Daffodil Smart City corridor)
        $stopsData = [
            ['code' => 'DEMO-DSC', 'name' => '[DEMO] Daffodil Smart City (DSC) Main Gate', 'landmark' => 'Birulia, Ashulia, Savar', 'latitude' => 23.876895, 'longitude' => 90.320159, 'is_campus_stop' => true],
            ['code' => 'DEMO-BIR', 'name' => '[DEMO] Birulia Bridge', 'landmark' => 'Birulia Road Junction', 'latitude' => 23.854200, 'longitude' => 90.341800, 'is_campus_stop' => false],
            ['code' => 'DEMO-M14', 'name' => '[DEMO] Mirpur 14 Bus Stand', 'landmark' => 'Near Police Staff College', 'latitude' => 23.798500, 'longitude' => 90.386500, 'is_campus_stop' => false],
            ['code' => 'DEMO-M10', 'name' => '[DEMO] Mirpur 10 Roundabout', 'landmark' => 'Metro Station Gate B', 'latitude' => 23.806924, 'longitude' => 90.368698, 'is_campus_stop' => false],
            ['code' => 'DEMO-M01', 'name' => '[DEMO] Mirpur 1 Sony Square', 'landmark' => 'Sony Cinema Hall', 'latitude' => 23.795604, 'longitude' => 90.353654, 'is_campus_stop' => false],
            ['code' => 'DEMO-UTT', 'name' => '[DEMO] Uttara House Building', 'landmark' => 'Sector 7 Main Road', 'latitude' => 23.874400, 'longitude' => 90.400500, 'is_campus_stop' => false],
            ['code' => 'DEMO-ABD', 'name' => '[DEMO] Abdullahpur Bus Stand', 'landmark' => 'Dhaka-Mymensingh Highway', 'latitude' => 23.879800, 'longitude' => 90.400900, 'is_campus_stop' => false],
            ['code' => 'DEMO-DHM', 'name' => '[DEMO] Dhanmondi 27 (Sobhanbag)', 'landmark' => 'Mirpur Road', 'latitude' => 23.754700, 'longitude' => 90.376100, 'is_campus_stop' => false],
            ['code' => 'DEMO-GAB', 'name' => '[DEMO] Gabtoli Bus Terminal', 'landmark' => 'Aminbazar Approach', 'latitude' => 23.783700, 'longitude' => 90.344200, 'is_campus_stop' => false],
        ];

        $stops = [];
        foreach ($stopsData as $s) {
            $stops[$s['code']] = Stop::updateOrCreate(
                ['code' => $s['code']],
                array_merge($s, ['is_active' => true, 'is_demo' => true])
            );
        }

        // 3. Demo Routes with GeoJSON LineStrings
        $routesData = [
            [
                'code' => 'DEMO-R1',
                'name' => '[DEMO] Mirpur 10 – DSC Express',
                'origin_name' => '[DEMO] Mirpur 10 Roundabout',
                'destination_name' => '[DEMO] Daffodil Smart City (DSC)',
                'color_hex' => '#2563EB',
                'distance_km' => 14.2,
                'estimated_duration_min' => 42,
                'description' => 'Sample demonstration route connecting Mirpur corridor to DSC campus.',
                'stop_codes' => ['DEMO-M14', 'DEMO-M10', 'DEMO-M01', 'DEMO-BIR', 'DEMO-DSC'],
                'distances' => [0.0, 2.6, 5.1, 10.4, 14.2],
                'minutes' => [0, 9, 18, 31, 42],
            ],
            [
                'code' => 'DEMO-R2',
                'name' => '[DEMO] Uttara – DSC Campus Link',
                'origin_name' => '[DEMO] Uttara House Building',
                'destination_name' => '[DEMO] Daffodil Smart City (DSC)',
                'color_hex' => '#0D9488',
                'distance_km' => 12.8,
                'estimated_duration_min' => 38,
                'description' => 'Sample demonstration route from Uttara Sector 7 via Abdullahpur to DSC.',
                'stop_codes' => ['DEMO-UTT', 'DEMO-ABD', 'DEMO-BIR', 'DEMO-DSC'],
                'distances' => [0.0, 1.4, 8.9, 12.8],
                'minutes' => [0, 6, 26, 38],
            ],
            [
                'code' => 'DEMO-R3',
                'name' => '[DEMO] Dhanmondi – Gabtoli – DSC',
                'origin_name' => '[DEMO] Dhanmondi 27 (Sobhanbag)',
                'destination_name' => '[DEMO] Daffodil Smart City (DSC)',
                'color_hex' => '#7C3AED',
                'distance_km' => 18.5,
                'estimated_duration_min' => 55,
                'description' => 'Sample demonstration route from Dhanmondi 27 through Gabtoli to DSC.',
                'stop_codes' => ['DEMO-DHM', 'DEMO-GAB', 'DEMO-M01', 'DEMO-BIR', 'DEMO-DSC'],
                'distances' => [0.0, 5.4, 8.1, 14.3, 18.5],
                'minutes' => [0, 16, 25, 42, 55],
            ],
        ];

        $routes = [];
        foreach ($routesData as $r) {
            $coords = array_map(
                fn ($code) => [(float) $stops[$code]->longitude, (float) $stops[$code]->latitude],
                $r['stop_codes']
            );

            $route = Route::updateOrCreate(
                ['code' => $r['code']],
                [
                    'name' => $r['name'],
                    'slug' => Str::slug($r['code'].'-'.$r['name']),
                    'origin_name' => $r['origin_name'],
                    'destination_name' => $r['destination_name'],
                    'color_hex' => $r['color_hex'],
                    'distance_km' => $r['distance_km'],
                    'estimated_duration_min' => $r['estimated_duration_min'],
                    'geometry_geojson' => [
                        'type' => 'LineString',
                        'coordinates' => $coords,
                    ],
                    'description' => $r['description'],
                    'is_active' => true,
                    'is_demo' => true,
                ]
            );

            foreach ($r['stop_codes'] as $idx => $code) {
                RouteStop::updateOrCreate(
                    ['route_id' => $route->id, 'stop_id' => $stops[$code]->id, 'direction' => 'outbound'],
                    [
                        'stop_order' => $idx + 1,
                        'distance_from_start_km' => $r['distances'][$idx],
                        'estimated_minutes_from_start' => $r['minutes'][$idx],
                        'average_dwell_seconds' => 45,
                    ]
                );
            }

            // Return direction
            $reversedCodes = array_reverse($r['stop_codes']);
            $totalDist = end($r['distances']);
            $totalMin = end($r['minutes']);
            foreach ($reversedCodes as $idx => $code) {
                $origIdx = count($r['stop_codes']) - 1 - $idx;
                RouteStop::updateOrCreate(
                    ['route_id' => $route->id, 'stop_id' => $stops[$code]->id, 'direction' => 'return'],
                    [
                        'stop_order' => $idx + 1,
                        'distance_from_start_km' => round($totalDist - $r['distances'][$origIdx], 2),
                        'estimated_minutes_from_start' => $totalMin - $r['minutes'][$origIdx],
                        'average_dwell_seconds' => 45,
                    ]
                );
            }

            Conversation::updateOrCreate(
                ['type' => 'route', 'route_id' => $route->id],
                ['title' => $route->name.' Chat', 'is_locked' => false]
            );

            $routes[$r['code']] = $route;
        }

        // 4. Demo Buses, Schedules, Trips, and initial LiveBusPosition records (marked ESTIMATED / OFFLINE until real GPS reports arrive)
        $busesData = [
            ['bus_number' => 'DEMO-BUS-01', 'registration_number' => 'DEMO-DHAKA-11-0001', 'name' => '[DEMO] Dolphin 01', 'bus_type' => 'standard', 'capacity' => 52, 'route_code' => 'DEMO-R1', 'status' => 'estimated', 'lat' => 23.806924, 'lng' => 90.368698, 'next_stop' => 'DEMO-M01', 'eta' => 9],
            ['bus_number' => 'DEMO-BUS-02', 'registration_number' => 'DEMO-DHAKA-11-0002', 'name' => '[DEMO] Dolphin 02', 'bus_type' => 'ac', 'capacity' => 45, 'route_code' => 'DEMO-R2', 'status' => 'estimated', 'lat' => 23.874400, 'lng' => 90.400500, 'next_stop' => 'DEMO-ABD', 'eta' => 6],
            ['bus_number' => 'DEMO-BUS-03', 'registration_number' => 'DEMO-DHAKA-11-0003', 'name' => '[DEMO] Suryamukhi 03', 'bus_type' => 'standard', 'capacity' => 52, 'route_code' => 'DEMO-R3', 'status' => 'offline', 'lat' => 23.754700, 'lng' => 90.376100, 'next_stop' => 'DEMO-GAB', 'eta' => null],
        ];

        foreach ($busesData as $b) {
            $route = $routes[$b['route_code']];
            $bus = Bus::updateOrCreate(
                ['bus_number' => $b['bus_number']],
                [
                    'registration_number' => $b['registration_number'],
                    'name' => $b['name'],
                    'bus_type' => $b['bus_type'],
                    'capacity' => $b['capacity'],
                    'operational_status' => 'active',
                    'is_demo' => true,
                    'notes' => 'Demonstration vehicle for testing UTransit tracking workflows.',
                ]
            );

            $bus->routes()->syncWithoutDetaching([$route->id => ['is_primary' => true]]);

            $schedule = Schedule::updateOrCreate(
                ['route_id' => $route->id, 'bus_id' => $bus->id, 'direction' => 'outbound', 'departure_time' => '07:30:00'],
                [
                    'arrival_time' => '08:15:00',
                    'days_of_week' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                    'is_active' => true,
                    'is_demo' => true,
                    'notes' => '[DEMO] Morning campus departure',
                ]
            );

            Schedule::updateOrCreate(
                ['route_id' => $route->id, 'bus_id' => $bus->id, 'direction' => 'return', 'departure_time' => '16:30:00'],
                [
                    'arrival_time' => '17:20:00',
                    'days_of_week' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                    'is_active' => true,
                    'is_demo' => true,
                    'notes' => '[DEMO] Afternoon return from DSC',
                ]
            );

            $trip = Trip::updateOrCreate(
                ['bus_id' => $bus->id, 'route_id' => $route->id, 'status' => 'in_progress', 'is_demo' => true],
                [
                    'schedule_id' => $schedule->id,
                    'direction' => 'outbound',
                    'scheduled_departure_at' => now()->subMinutes(15),
                    'actual_departure_at' => now()->subMinutes(13),
                    'started_at' => now()->subMinutes(13),
                    'delay_minutes' => 2,
                ]
            );

            // Never mark seeded demo coordinates as verified LIVE GPS — only ESTIMATED or OFFLINE
            LiveBusPosition::updateOrCreate(
                ['bus_id' => $bus->id],
                [
                    'route_id' => $route->id,
                    'trip_id' => $trip->id,
                    'tracking_status' => $b['status'],
                    'latitude' => $b['lat'],
                    'longitude' => $b['lng'],
                    'speed_kmh' => null,
                    'heading_deg' => 315.0,
                    'confidence_score' => $b['status'] === 'estimated' ? 35.0 : 0.0,
                    'confidence_breakdown' => [
                        'note' => 'Demo schedule-based estimate — awaiting live passenger GPS contributions.',
                    ],
                    'active_contributors_count' => 0,
                    'next_stop_id' => $stops[$b['next_stop']]->id,
                    'next_stop_eta_minutes' => $b['eta'],
                    'destination_eta_minutes' => $b['eta'] ? $b['eta'] + 24 : null,
                    'delay_minutes' => 2,
                    'eta_confidence' => $b['status'] === 'estimated' ? 40.0 : null,
                    'eta_basis' => $b['status'] === 'estimated' ? 'schedule_only' : null,
                    'is_stopped' => false,
                    'current_location_label' => $b['status'] === 'estimated'
                        ? '[DEMO] Schedule estimate near '.$stops[$b['next_stop']]->name
                        : 'Awaiting GPS contributors',
                    'last_gps_at' => null,
                    'calculated_at' => now(),
                ]
            );

            Conversation::updateOrCreate(
                ['type' => 'bus', 'bus_id' => $bus->id],
                ['title' => $bus->bus_number.' Passenger Room', 'is_locked' => false]
            );
        }

        // 5. Demo Announcements
        Announcement::updateOrCreate(
            ['title' => '[DEMO] Welcome to UTransit — Passenger-Powered Live Bus Tracking'],
            [
                'author_id' => $transportAdmin->id,
                'category' => 'notice',
                'priority' => 'normal',
                'body' => 'This environment contains clearly labeled [DEMO] routes and buses. Sign in and use "Share My Bus Location" while travelling to test live GPS verification and real-time bus updates.',
                'starts_at' => now()->subHour(),
                'expires_at' => now()->addMonths(3),
                'is_published' => true,
                'is_demo' => true,
            ]
        );
    }
}
