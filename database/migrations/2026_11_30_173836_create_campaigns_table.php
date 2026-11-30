<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('core_brief');
            $table->string('source_url', 2048)->nullable();
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->string('status', 32)->default('drafted');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::table('social_posts', function (Blueprint $table): void {
            $table->foreign('campaign_id')->references('id')->on('campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('social_posts', function (Blueprint $table): void {
            $table->dropForeign(['campaign_id']);
        });

        Schema::dropIfExists('campaigns');
    }
};
