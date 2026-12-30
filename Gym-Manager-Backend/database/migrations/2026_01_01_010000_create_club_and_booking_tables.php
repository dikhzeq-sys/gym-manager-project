<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('name', 150);
            $table->string('city', 120);
            $table->string('district', 120)->nullable();
            $table->string('address');
            $table->text('description')->nullable();
            $table->json('facilities')->nullable();
            $table->json('hours')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('timezone', 64);
            $table->string('status', 20)->default('pending');
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'city', 'district']);
        });
        Schema::create('visit_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->string('activity', 120);
            $table->dateTime('starts_at');
            $table->unsignedInteger('capacity');
            $table->timestamps();
            $table->unique(['club_id', 'activity', 'starts_at']);
        });
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_slot_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 20)->default('pending');
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['visit_slot_id', 'status']);
        });
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action', 80);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('outcome', 40);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('visit_slots');
        Schema::dropIfExists('clubs');
    }
};
