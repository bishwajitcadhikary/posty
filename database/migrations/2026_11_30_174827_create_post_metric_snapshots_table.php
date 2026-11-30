<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_metric_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_post_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('replies')->default(0);
            $table->unsignedInteger('reposts')->default(0);
            $table->unsignedInteger('link_clicks')->default(0);
            $table->decimal('engagement_rate', 7, 4)->default(0);
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['social_post_id', 'captured_at']);
            $table->index(['user_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_metric_snapshots');
    }
};
