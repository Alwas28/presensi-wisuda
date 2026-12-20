<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_attendees_per_invitation')->default(2)->after('allow_reentry');
        });

        Schema::create('scan_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_gate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task', 20)->nullable();
            $table->unsignedInteger('pending_count')->default(0);
            $table->dateTime('last_downloaded_at')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'task', 'released_at']);
        });

        Schema::table('invitation_attendees', function (Blueprint $table) {
            $table->dateTime('consumption_taken_at')->nullable()->after('last_movement_at');
        });

        Schema::table('scan_logs', function (Blueprint $table) {
            $table->string('task', 20)->default('arrival')->after('direction');
            $table->foreignId('scan_device_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });

        Schema::table('attendance_movements', function (Blueprint $table) {
            $table->boolean('is_duplicate')->default(false)->after('occurred_at');
        });

        Schema::create('service_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invitation_attendee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_log_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('service', 30)->default('consumption');
            $table->dateTime('claimed_at');
            $table->boolean('is_duplicate')->default(false);
            $table->timestamps();

            $table->index(['event_id', 'service', 'is_duplicate']);
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->index(['event_id', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropIndex(['event_id', 'updated_at']);
        });
        Schema::dropIfExists('service_claims');
        Schema::table('attendance_movements', function (Blueprint $table) {
            $table->dropColumn('is_duplicate');
        });
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scan_device_id');
            $table->dropColumn('task');
        });
        Schema::table('invitation_attendees', function (Blueprint $table) {
            $table->dropColumn('consumption_taken_at');
        });
        Schema::dropIfExists('scan_devices');
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('max_attendees_per_invitation');
        });
    }
};
