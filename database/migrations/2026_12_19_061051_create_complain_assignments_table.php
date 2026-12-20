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
        Schema::create('complain_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('complaint_id')
                ->constrained('complaints')
                ->restrictOnDelete();

            $table->foreignId('officer_id')
                ->constrained('users')
                ->restrictOnDelete(); // pengguna (petugas) yang menerima tugas

            $table->foreignId('assigned_by')
                ->constrained('users')
                ->restrictOnDelete();
            
            $table->text('instruction')->nullable();
            $table->timestamp('assigned_at'); // waktu penugasan dimulai
            $table->timestamp('unassigned_at')->nullable(); // waktu penugasan berakhir/ dialihkan

            $table->timestamps();

            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complain_assignments');
    }
};
