<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `center_id` is the center whose games an lfstats rating comes from. NULL means all
     * centers, as with `players.center_id`; a typed estimate (games 0) has no games, so it is
     * always NULL.
     */
    public function up(): void
    {
        Schema::create('player_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('position');
            $table->float('avg_mvp');
            $table->float('avg_accuracy')->nullable();
            $table->unsignedInteger('games')->default(0);
            $table->foreignId('center_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['player_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('player_positions');
    }
};
