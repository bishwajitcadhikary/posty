<?php

use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comment_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialComment::class)->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('state', 64)->default('pending_approval');
            $table->text('draft_text');
            $table->text('final_text')->nullable();
            $table->string('tone_modifier', 32)->default('default');
            $table->string('decision', 32)->nullable();
            $table->bigInteger('decided_by_telegram_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at');
            $table->string('published_platform_reply_id')->nullable();
            $table->string('idempotency_key')->unique();
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->unsignedBigInteger('edit_prompt_message_id')->nullable();
            $table->boolean('awaiting_edit_reply')->default(false);
            $table->boolean('stop_conversation')->default(false);
            $table->timestamps();

            $table->index(['social_comment_id', 'version']);
            $table->index(['state', 'expires_at']);
            $table->index(['awaiting_edit_reply', 'edit_prompt_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_drafts');
    }
};
