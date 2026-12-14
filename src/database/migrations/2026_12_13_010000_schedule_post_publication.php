<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['under-moderation' => 'На модерации', 'scheduled' => 'Запланирован'] as $alias => $title) {
            if (! DB::table('post_statuses')->where('alias', $alias)->exists()) {
                DB::table('post_statuses')->insert([
                    'alias' => $alias,
                    'title' => $title,
                    'for_create' => false,
                ]);
            }
        }

        Schema::table('posts', function (Blueprint $table) {
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->index(['status_id', 'scheduled_at']);
            $table->index(['status_id', 'published_at', 'id']);
        });

        DB::table('posts')
            ->whereIn('status_id', DB::table('post_statuses')->where('alias', 'published')->select('id'))
            ->update(['published_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        // При откате отложенные посты должны остаться закрытыми.
        DB::table('posts')
            ->whereIn('status_id', DB::table('post_statuses')->where('alias', 'scheduled')->select('id'))
            ->update(['status_id' => DB::table('post_statuses')->where('alias', 'draft')->value('id')]);

        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['status_id', 'scheduled_at']);
            $table->dropIndex(['status_id', 'published_at', 'id']);
            $table->dropColumn(['scheduled_at', 'published_at']);
        });
    }
};
