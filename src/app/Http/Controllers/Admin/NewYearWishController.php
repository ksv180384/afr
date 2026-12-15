<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Support\NewYearWishes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NewYearWishController extends Controller
{
    public function __construct(private readonly NewYearWishes $wishes) {}

    public function index(): Response
    {
        return Inertia::render('NewYearWishes', [
            'authUser' => Helper::getUserData(),
            'wishes' => $this->wishes->catalog(),
            'notice' => session('wishNotice'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->wishes->save($this->validateWish($request));

        return to_route('admin.new-year-wishes.index')->with('wishNotice', 'Пожелание добавлено.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $this->wishes->save($this->validateWish($request), $id);

        return to_route('admin.new-year-wishes.index')->with('wishNotice', 'Пожелание сохранено.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $this->wishes->delete($id);

        return to_route('admin.new-year-wishes.index')->with('wishNotice', 'Пожелание удалено.');
    }

    private function validateWish(Request $request): array
    {
        return $request->validate([
            'text' => ['required', 'string', 'max:300'],
            'translation' => ['required', 'string', 'max:300'],
        ], [
            'text.required' => 'Введите пожелание на французском.',
            'translation.required' => 'Введите перевод на русский.',
            'max.string' => 'Допустимо не более :max символов.',
        ]);
    }
}
