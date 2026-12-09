<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_main_admin')->default(false)->index();
        });

        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('dentists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('appointment_duration_minutes');
            $table->timestamps();
        });

        Schema::create('specialties', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('description', 1000)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('dentist_specialty', function (Blueprint $table): void {
            $table->foreignId('dentist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialty_id')->constrained()->cascadeOnDelete();
            $table->primary(['dentist_id', 'specialty_id']);
            $table->timestamps();
        });

        Schema::create('dentist_working_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dentist_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
            $table->index(['dentist_id', 'weekday']);
        });

        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('dentist_id')->constrained()->restrictOnDelete();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->dateTime('arrived_at')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'starts_at']);
            $table->index(['dentist_id', 'starts_at', 'ends_at']);
        });

        Schema::create('patient_booking_restrictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('lifted_at')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'ends_at', 'lifted_at']);
        });

        Schema::create('medical_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('dentist_id')->constrained()->restrictOnDelete();
            $table->text('diagnosis');
            $table->text('prescriptions')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_records');
        Schema::dropIfExists('patient_booking_restrictions');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('dentist_working_schedules');
        Schema::dropIfExists('dentist_specialty');
        Schema::dropIfExists('specialties');
        Schema::dropIfExists('dentists');
        Schema::dropIfExists('patients');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'is_main_admin']);
        });
    }
};
