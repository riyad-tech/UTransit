<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gps_contributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_hash', 128)->index();
            $table->string('platform', 30)->default('web'); // web, pwa, android, ios
            $table->string('status', 20)->default('active')->index(); // active, stopped, auto_stopped, revoked
            $table->boolean('confirmed_on_bus')->default(true);
            $table->timestamp('consent_accepted_at');
            $table->timestamp('started_at');
            $table->timestamp('stopped_at')->nullable();
            $table->string('stop_reason', 100)->nullable();
            $table->unsignedInteger('reports_count')->default(0);
            $table->timestamp('last_report_at')->nullable()->index();
            $table->timestamps();
            $table->index(['bus_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        // Raw GPS history — strictly private, never exposed publicly, pruned by retention policy
        Schema::create('gps_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_id')->constrained('gps_contributions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_hash', 128)->index();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 8, 2)->default(15.00);
            $table->decimal('speed_kmh', 6, 2)->nullable();
            $table->decimal('heading_deg', 6, 2)->nullable();
            $table->unsignedTinyInteger('battery_level')->nullable();
            $table->timestamp('reported_at')->index();
            $table->timestamp('received_at')->index();
            $table->boolean('is_processed')->default(false)->index();
            $table->timestamps();
            $table->index(['bus_id', 'reported_at']);
            $table->index(['bus_id', 'device_hash', 'reported_at']);
        });

        Schema::create('gps_verification_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gps_report_id')->unique()->constrained('gps_reports')->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_valid')->default(false)->index();
            $table->boolean('is_outlier')->default(false)->index();
            $table->boolean('is_suspicious')->default(false)->index();
            $table->decimal('distance_to_route_meters', 10, 2)->nullable();
            $table->decimal('snapped_latitude', 10, 7)->nullable();
            $table->decimal('snapped_longitude', 10, 7)->nullable();
            $table->decimal('computed_speed_kmh', 7, 2)->nullable();
            $table->decimal('accuracy_score', 5, 2)->default(0);
            $table->decimal('route_match_score', 5, 2)->default(0);
            $table->decimal('speed_score', 5, 2)->default(0);
            $table->decimal('heading_score', 5, 2)->default(0);
            $table->decimal('overall_report_score', 5, 2)->default(0);
            $table->json('rejection_reasons')->nullable();
            $table->timestamp('verified_at')->index();
            $table->timestamps();
            $table->index(['bus_id', 'is_valid', 'verified_at']);
        });

        // Aggregated verified bus-level live position (separate from raw GPS history)
        Schema::create('live_bus_positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bus_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tracking_status', 20)->default('offline')->index(); // live, estimated, offline
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('raw_latitude', 10, 7)->nullable();
            $table->decimal('raw_longitude', 10, 7)->nullable();
            $table->decimal('speed_kmh', 6, 2)->nullable();
            $table->decimal('heading_deg', 6, 2)->nullable();
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->json('confidence_breakdown')->nullable();
            $table->unsignedSmallInteger('active_contributors_count')->default(0);
            $table->foreignId('next_stop_id')->nullable()->constrained('stops')->nullOnDelete();
            $table->unsignedSmallInteger('next_stop_eta_minutes')->nullable();
            $table->unsignedSmallInteger('destination_eta_minutes')->nullable();
            $table->integer('delay_minutes')->default(0);
            $table->decimal('eta_confidence', 5, 2)->nullable();
            $table->string('eta_basis', 60)->nullable(); // live_gps_and_route, last_known_and_schedule, schedule_only
            $table->boolean('is_stopped')->default(false);
            $table->boolean('route_deviation_detected')->default(false);
            $table->string('current_location_label', 180)->nullable();
            $table->timestamp('last_gps_at')->nullable()->index();
            $table->timestamp('calculated_at')->nullable()->index();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            $hasPostgis = DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'postgis'");
            if ($hasPostgis) {
                DB::statement('ALTER TABLE gps_reports ADD COLUMN IF NOT EXISTS location geography(Point, 4326)');
                DB::statement('CREATE INDEX IF NOT EXISTS gps_reports_location_gist_idx ON gps_reports USING GIST (location)');
                DB::statement('ALTER TABLE live_bus_positions ADD COLUMN IF NOT EXISTS location geography(Point, 4326)');
                DB::statement('CREATE INDEX IF NOT EXISTS live_bus_positions_location_gist_idx ON live_bus_positions USING GIST (location)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('live_bus_positions');
        Schema::dropIfExists('gps_verification_results');
        Schema::dropIfExists('gps_reports');
        Schema::dropIfExists('gps_contributions');
    }
};
