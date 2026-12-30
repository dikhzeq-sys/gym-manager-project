<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('role', 16);
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->unique(['club_id', 'user_id', 'role']);
        });
        Schema::create('trainer_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->string('email');
            $table->char('token_digest', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['club_id', 'email']);
        });
        Schema::create('trainer_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('trainer_id')->constrained('users');
            $table->foreignId('member_id')->constrained('users');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('training_notes')->nullable();
            $table->timestamps();
            $table->index(['trainer_id', 'starts_at', 'ends_at']);
        });
        Schema::create('training_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trainer_assignment_id')->constrained();
            $table->dateTime('scheduled_at');
            $table->string('topic', 160);
            $table->timestamps();
            $table->unique(['trainer_assignment_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_sessions');
        Schema::dropIfExists('trainer_assignments');
        Schema::dropIfExists('trainer_invitations');
        Schema::dropIfExists('club_roles');
    }
};
