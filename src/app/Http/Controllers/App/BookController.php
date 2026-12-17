<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Models\BookBookmark;
use App\Services\Books\BookLibrary;
use App\Support\InertiaSeoMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BookController
{
    public function __construct(private BookLibrary $books) {}

    public function index(Request $request): Response
    {
        $catalog = $this->books->catalog();
        if ($reader = $request->user()) {
            foreach (BookBookmark::forReader($reader->id) as $slug => $state) {
                if (isset($catalog[$slug])) {
                    $catalog[$slug]['bookmark'] = $state;
                }
            }
        }

        return InertiaSeoMeta::render('Books/Index', [
            'authUser' => Helper::getUserData(),
            'books' => array_values($catalog),
        ]);
    }

    public function read(Request $request, string $slug, int $number): Response|RedirectResponse
    {
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        $chapter = $this->books->chapter($slug, $number);
        $book = $this->books->catalog()[$slug];
        if ($reader = $request->user()) {
            $state = BookBookmark::where('user_id', $reader->id)->where('slug', $slug)->first()?->state();
            $book['bookmark'] = $state;
            $resume = $state['position']['number'] ?? null;
            if ($request->boolean('resume') && $resume && $resume !== $number
                && in_array($resume, array_column($book['chapters'], 'number'), true)) {
                return redirect()->route('books.read', ['slug' => $slug, 'number' => $resume, 'resume' => 1]);
            }
        }
        $version = hash('sha256', implode('', array_column($chapter['sentences'], 'take')));

        return InertiaSeoMeta::render('Books/Read', [
            'authUser' => Helper::getUserData(),
            'book' => $book,
            'chapter' => $chapter,
            'audioUrl' => route('books.audio', compact('slug', 'number', 'version'), false),
        ]);
    }

    public function audio(string $slug, int $number): BinaryFileResponse
    {
        $path = $this->books->track($this->books->chapter($slug, $number));

        return response()->file($path, ['Content-Type' => 'audio/mpeg'])->setPublic()->setMaxAge(86400);
    }
}
