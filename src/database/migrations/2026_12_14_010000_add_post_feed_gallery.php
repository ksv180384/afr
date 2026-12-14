<?php

use App\Models\Post\Post;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedInteger('images_count')->default(0);
            $table->mediumText('feed_preview')->nullable();
        });

        // Backfill without changing post text, publication dates or updated_at.
        Post::query()->select(['id', 'content', 'preview'])
            ->where('content', 'like', '%<img%')
            ->chunkById(100, function ($posts) {
                foreach ($posts as $post) {
                    DB::table('posts')->where('id', $post->id)->update($post->feedGalleryAttributes());
                }
            });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['images_count', 'feed_preview']);
        });
    }
};
