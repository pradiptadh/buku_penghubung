<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Checklist kegiatan harian (gaya EdLink): baris ada = kegiatan selesai.
        Schema::create('schedule_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_slot_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('marked_by')->nullable()->constrained('users');
            $table->timestamp('marked_at');
            $table->unique(['schedule_slot_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_progress');
    }
};
