<?php

namespace App\Http\Controllers\Admin\Post;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Post\PostTag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PostTagController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Post/Tags', [
            'authUser' => Helper::getUserData(),
            'tags' => PostTag::query()->withCount('posts')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new PostTag());
    }

    public function update(Request $request, PostTag $tag): RedirectResponse
    {
        return $this->save($request, $tag);
    }

    public function destroy(int $tag): RedirectResponse
    {
        PostTag::query()->whereKey($tag)->delete();

        return to_route('admin.post-tags.index');
    }

    private function save(Request $request, PostTag $tag): RedirectResponse
    {
        $unique = Rule::unique(PostTag::class, 'title');
        if ($tag->exists) {
            $unique->ignore($tag);
        }

        $duplicate = 'Тег с таким названием уже есть.';
        $fields = $request->validate(['title' => ['bail', 'required', 'string', 'max:80', $unique]], [
            'title.required' => 'Введите название тега.',
            'title.max' => 'Название тега может содержать до 80 символов.',
            'title.unique' => $duplicate,
        ]);

        try {
            $tag->fill($fields)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => $duplicate]);
        }

        return to_route('admin.post-tags.index');
    }
}
