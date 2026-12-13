<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('avatar_url')->nullable()->after('phone');
            $table->string('status', 20)->default('active')->index()->after('avatar_url');
            $table->boolean('is_verified')->default(false)->after('status');
            $table->string('fcm_token')->nullable()->after('is_verified');
            $table->string('device_hash', 128)->nullable()->index()->after('fcm_token');
            $table->timestamp('last_active_at')->nullable()->index()->after('device_hash');
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('display_name', 100);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('display_name', 120);
            $table->string('group', 50)->index();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('student_id_number', 50)->nullable()->unique();
            $table->string('department', 120)->nullable();
            $table->string('batch', 40)->nullable();
            $table->string('campus', 120)->default('Daffodil Smart City (DSC)');
            $table->string('emergency_contact', 40)->nullable();
            $table->boolean('gps_contribution_opt_in')->default(false);
            $table->timestamp('gps_consent_at')->nullable();
            $table->decimal('trust_score', 5, 2)->default(75.00);
            $table->unsignedInteger('total_contributions')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'phone',
                'avatar_url',
                'status',
                'is_verified',
                'fcm_token',
                'device_hash',
                'last_active_at',
            ]);
        });
    }
};
