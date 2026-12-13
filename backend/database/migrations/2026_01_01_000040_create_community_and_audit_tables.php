<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favourite_buses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->boolean('arrival_alert_enabled')->default(true);
            $table->unsignedSmallInteger('alert_minutes_before')->default(10);
            $table->timestamps();
            $table->unique(['user_id', 'bus_id']);
        });

        Schema::create('favourite_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'route_id']);
        });

        Schema::create('favourite_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stop_id')->constrained()->cascadeOnDelete();
            $table->boolean('arrival_alert_enabled')->default(true);
            $table->unsignedSmallInteger('alert_minutes_before')->default(10);
            $table->timestamps();
            $table->unique(['user_id', 'stop_id']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50)->index(); // bus_approaching, bus_departure, route_change, delay, disruption, announcement
            $table->string('title', 180);
            $table->text('body');
            $table->json('data')->nullable();
            $table->string('channel', 30)->default('in_app'); // in_app, fcm, both
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20)->index(); // bus, route
            $table->foreignId('bus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_flagged')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('message_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('emoji', 16);
            $table->timestamps();
            $table->unique(['message_id', 'user_id', 'emoji']);
        });

        Schema::create('passenger_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 50)->index(); // delay, crowding, breakdown, safety, route_deviation, driver_conduct, other
            $table->string('severity', 20)->default('medium')->index(); // low, medium, high, critical
            $table->string('title', 180);
            $table->text('description');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 30)->default('open')->index(); // open, reviewing, resolved, dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 40)->default('notice')->index(); // notice, schedule_change, emergency, holiday, disruption
            $table->string('priority', 20)->default('normal')->index(); // low, normal, high, urgent
            $table->string('title', 200);
            $table->text('body');
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_published')->default(true)->index();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('lost_found_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16)->index(); // lost, found
            $table->string('item_name', 160);
            $table->text('description');
            $table->string('contact_info', 160)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->string('status', 20)->default('open')->index(); // open, claimed, resolved, closed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('lost_found_items');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('passenger_reports');
        Schema::dropIfExists('message_reactions');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('favourite_stops');
        Schema::dropIfExists('favourite_routes');
        Schema::dropIfExists('favourite_buses');
    }
};
