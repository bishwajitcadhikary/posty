<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commenters', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->string('platform_user_id');
            $table->string('handle');
            $table->string('display_name');
            $table->string('profile_url')->nullable();
            $table->unsignedInteger('interaction_count')->default(0);
            $table->timestamp('last_interacted_at')->nullable();
            $table->string('sentiment_summary')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['social_account_id', 'platform_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commenters');
    }
};
