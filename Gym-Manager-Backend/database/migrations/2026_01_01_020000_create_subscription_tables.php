<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->string('name', 140);
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('duration_days');
            $table->json('features')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();
            $table->index(['club_id', 'published']);
        });
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('plan_id')->constrained();
            $table->string('plan_name', 140);
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('duration_days');
            $table->string('request_key', 100);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
            $table->index(['user_id', 'club_id', 'ends_at']);
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained();
            $table->uuid('reference')->unique();
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20);
            $table->uuid('receipt_number')->nullable()->unique();
            $table->timestamps();
            $table->index(['subscription_id', 'status']);
        });
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->string('provider', 64);
            $table->string('provider_event_id', 150);
            $table->string('outcome', 20);
            $table->timestamps();
            $table->unique(['provider', 'provider_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
