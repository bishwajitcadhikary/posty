<?php

use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialPost::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Commenter::class)->constrained()->cascadeOnDelete();
            $table->foreignId('parent_comment_id')->nullable()->constrained('social_comments')->nullOnDelete();
            $table->foreignId('root_comment_id')->nullable()->constrained('social_comments')->nullOnDelete();
            $table->string('platform_comment_id');
            $table->unsignedTinyInteger('depth')->default(0);
            $table->text('body');
            $table->string('detected_language', 12)->nullable();
            $table->string('intent', 48)->nullable();
            $table->float('triage_confidence')->nullable();
            $table->boolean('is_spam')->default(false);
            $table->boolean('needs_priority_alert')->default(false);
            $table->string('ingested_via', 24)->default('webhook');
            $table->jsonb('raw_payload')->nullable();
            $table->timestamp('commented_at');
            $table->timestamps();

            $table->unique(['social_account_id', 'platform_comment_id']);
            $table->index(['social_post_id', 'root_comment_id', 'commented_at']);
            $table->index(['social_account_id', 'intent', 'is_spam']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_comments');
    }
};
