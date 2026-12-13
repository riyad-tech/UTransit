<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buses', function (Blueprint $table): void {
            $table->id();
            $table->string('bus_number', 50)->unique();
            $table->string('registration_number', 60)->unique();
            $table->string('name', 120)->nullable();
            $table->string('bus_type', 40)->default('standard'); // standard, ac, shuttle, minibus
            $table->unsignedSmallInteger('capacity')->default(45);
            $table->string('operational_status', 30)->default('active')->index(); // active, maintenance, inactive
            $table->boolean('is_demo')->default(false)->index();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('routes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->string('origin_name', 120);
            $table->string('destination_name', 120);
            $table->string('color_hex', 16)->default('#2563EB');
            $table->decimal('distance_km', 8, 2)->default(0);
            $table->unsignedSmallInteger('estimated_duration_min')->default(45);
            $table->json('geometry_geojson')->nullable(); // GeoJSON LineString coordinates [[lng, lat], ...]
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stops', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150)->index();
            $table->string('landmark', 200)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_campus_stop')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();
            $table->index(['latitude', 'longitude']);
        });

        Schema::create('route_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stop_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stop_order');
            $table->string('direction', 20)->default('outbound'); // outbound, return
            $table->decimal('distance_from_start_km', 8, 3)->default(0);
            $table->unsignedSmallInteger('estimated_minutes_from_start')->default(0);
            $table->unsignedSmallInteger('average_dwell_seconds')->default(45);
            $table->timestamps();
            $table->unique(['route_id', 'stop_id', 'direction']);
            $table->index(['route_id', 'direction', 'stop_order']);
        });

        Schema::create('bus_route', function (Blueprint $table): void {
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->primary(['bus_id', 'route_id']);
        });

        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 20)->default('outbound'); // outbound, return
            $table->string('departure_time', 8); // HH:MM:SS
            $table->string('arrival_time', 8)->nullable();
            $table->json('days_of_week')->nullable(); // ["sun","mon","tue","wed","thu"]
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_holiday_schedule')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_demo')->default(false);
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['route_id', 'direction', 'departure_time']);
        });

        Schema::create('trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 20)->default('outbound');
            $table->string('status', 20)->default('scheduled')->index(); // scheduled, in_progress, completed, cancelled
            $table->timestamp('scheduled_departure_at')->nullable()->index();
            $table->timestamp('actual_departure_at')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            $table->integer('delay_minutes')->default(0);
            $table->decimal('distance_covered_km', 8, 2)->default(0);
            $table->unsignedInteger('total_gps_reports')->default(0);
            $table->unsignedInteger('unique_contributors')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['bus_id', 'status']);
            $table->index(['route_id', 'status']);
        });

        // Add native PostGIS spatial columns & GIST indexes when running on PostgreSQL with PostGIS
        if (DB::getDriverName() === 'pgsql') {
            $hasPostgis = DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'postgis'");
            if ($hasPostgis) {
                DB::statement('ALTER TABLE routes ADD COLUMN IF NOT EXISTS geom geometry(LineString, 4326)');
                DB::statement('CREATE INDEX IF NOT EXISTS routes_geom_gist_idx ON routes USING GIST (geom)');
                DB::statement('ALTER TABLE stops ADD COLUMN IF NOT EXISTS location geography(Point, 4326)');
                DB::statement('CREATE INDEX IF NOT EXISTS stops_location_gist_idx ON stops USING GIST (location)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('bus_route');
        Schema::dropIfExists('route_stops');
        Schema::dropIfExists('stops');
        Schema::dropIfExists('routes');
        Schema::dropIfExists('buses');
    }
};
