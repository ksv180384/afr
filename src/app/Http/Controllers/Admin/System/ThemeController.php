<?php

namespace App\Http\Controllers\Admin\System;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Support\SiteThemes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ThemeController extends Controller
{
    public function index(SiteThemes $themes): Response
    {
        return Inertia::render('System/Themes', [
            'authUser' => Helper::getUserData(),
            ...$themes->catalog(),
            'notice' => session('themeNotice'),
        ]);
    }

    public function activate(Request $request, SiteThemes $themes): RedirectResponse
    {
        $data = $request->validate(['id' => ['required', 'string', 'max:36']]);
        $themes->activate($data['id']);

        return to_route('admin.themes.index')->with('themeNotice', 'Оформление сайта изменено.');
    }

    public function store(Request $request, SiteThemes $themes): RedirectResponse
    {
        $themes->save($this->palette($request));

        return to_route('admin.themes.index')->with('themeNotice', 'Тема создана. Её можно включить в списке.');
    }

    public function update(Request $request, SiteThemes $themes, string $id): RedirectResponse
    {
        $themes->save($this->palette($request), $id);

        return to_route('admin.themes.index')->with('themeNotice', 'Изменения сохранены.');
    }

    public function destroy(SiteThemes $themes, string $id): RedirectResponse
    {
        $themes->delete($id);

        return to_route('admin.themes.index')->with('themeNotice', 'Тема удалена.');
    }

    private function palette(Request $request): array
    {
        $color = ['required', 'string', 'regex:'.SiteThemes::COLOR];

        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'header' => $color,
            'button' => $color,
            'background' => $color,
        ], [
            'name.required' => 'Укажите название темы.',
            'name.max' => 'Название не должно превышать 60 символов.',
            '*.regex' => 'Выберите цвет в формате #RRGGBB.',
        ]);
    }
}
