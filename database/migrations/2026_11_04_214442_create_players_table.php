<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `vip` keeps a player in every matchmade game unless they are benched, for travellers
     * who drove in to play.
     *
     * `match_partner_id` and `match_modifier` are a match lock: two players who face each
     * other in every matchmade game, at positions `match_modifier` allows when it is set.
     * Both players' rows hold the lock, each naming the other, so a partner can only be
     * named once and `match_partner_id` is unique.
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
            $table->boolean('vip')->default(false);

            $table->foreignId('match_partner_id')->nullable()->unique()->constrained('players')->nullOnDelete();
            $table->string('match_modifier')->nullable();

            $table->float('avg_mvp')->nullable();

            $table->unsignedBigInteger('games_played')->default(0);

            $table->string('ipl_id')->nullable()->index();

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
