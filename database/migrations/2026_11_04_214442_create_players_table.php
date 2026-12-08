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
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            
            $table->string('codename');

            $table->string('zone')->default('player-pool');

            $table->integer('slot')->nullable();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('modifier')->nullable();

            $table->float('avg_mvp')->nullable();

            $table->unsignedBigInteger('games_played')->default(0);
        
            $table->unsignedBigInteger('lfstats_id')->nullable();

            $table->foreignId('center_id')->nullable()->constrained()->nullOnDelete();

            $table->index(['user_id', 'zone']);
            
            $table->timestamps();

            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
