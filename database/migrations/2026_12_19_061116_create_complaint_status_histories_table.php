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
        Schema::create('complaint_status_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('complaint_id')
                ->constrained('complaints')
                ->restrictOnDelete();

            $table->foreignId('actor_id')
            ->constrained('users')
            ->restrictOnDelete();

            $table->string('from_status', 30)->nullable(); // status sebelum di ubah (null) saat awal dibuat
            $table->string('to_status', 30);
            $table->text('note')->nullable(); // catatan atau alasan perubahan status
            $table->boolean('is_public')->default(true); // apakah catatan terlihat oleh pelapor (warga)

            $table->timestamps();

            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complaint_status_histories');
    }
};
