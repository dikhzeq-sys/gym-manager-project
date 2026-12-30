<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained();
            $table->char('token_digest', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
        });
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('subscription_id')->nullable()->constrained();
            $table->foreignId('attendance_token_id')->nullable()->unique()->constrained();
            $table->foreignId('operator_id')->constrained('users');
            $table->string('result', 32);
            $table->dateTime('scanned_at');
            $table->index(['club_id', 'scanned_at']);
        });
        Schema::create('expiry_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->unsignedTinyInteger('days_before');
            $table->dateTime('due_at');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
            $table->unique(['subscription_id', 'days_before']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expiry_notifications');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_tokens');
    }
};
