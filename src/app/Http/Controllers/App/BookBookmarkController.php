<?php

namespace App\Http\Controllers\App;

use App\Models\BookBookmark;
use App\Services\Books\BookLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BookBookmarkController
{
    public function index(Request $request): JsonResponse
    {
        $id = $request->user()->id;

        return response()->json(['account' => $id, 'bookmarks' => BookBookmark::forReader($id)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, BookLibrary $library, string $slug): JsonResponse
    {
        $clear = $request->isMethod('delete');
        $data = $request->validate([
            'account' => 'required|integer',
            'revision' => 'required|integer|min:0',
            'writer' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D'],
            'sequence' => 'required|integer|between:1,2147483647',
            ...($clear ? [] : [
                'number' => 'required|integer|between:1,9999',
                'ms' => 'required|integer|between:0,900000000',
            ]),
        ]);
        $reader = $request->user();
        // Another tab may have switched accounts since the page was loaded.
        abort_unless((int) $data['account'] === $reader->id, 403);

        if ($clear) {
            abort_unless(isset($library->catalog()[$slug]), 404);
        } else {
            $chapter = $library->chapter($slug, (int) $data['number']);
            if ($data['ms'] >= array_sum(array_column($chapter['sentences'], 'ms'))) {
                throw ValidationException::withMessages(['ms' => 'Позиция выходит за пределы главы.']);
            }
        }

        return DB::transaction(function () use ($reader, $slug, $clear, $data) {
            // Also serialize first writes, when there is no bookmark row to lock yet.
            $reader->newQuery()->whereKey($reader->id)->lockForUpdate()->firstOrFail(['id']);
            $bookmark = BookBookmark::where('user_id', $reader->id)->where('slug', $slug)->first();
            if ($bookmark) {
                // A pause or pagehide can reach the server before an earlier autosave.
                $stale = $bookmark->writer === $data['writer']
                    ? $bookmark->sequence >= (int) $data['sequence']
                    : $bookmark->revision !== (int) $data['revision'];
                if ($stale) {
                    return response()->json($bookmark->state(), 409);
                }
            } else {
                $bookmark = new BookBookmark;
                $bookmark->user_id = $reader->id;
                $bookmark->slug = $slug;
            }
            $bookmark->chapter_number = $clear ? null : $data['number'];
            $bookmark->position_ms = $clear ? null : $data['ms'];
            $bookmark->revision = ($bookmark->revision ?? 0) + 1;
            $bookmark->writer = $data['writer'];
            $bookmark->sequence = $data['sequence'];
            $bookmark->save();

            return response()->json($bookmark->state());
        }, 3);
    }
}
