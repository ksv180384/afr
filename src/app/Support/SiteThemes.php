<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class SiteThemes
{
    private const BUILT_IN = [
        'default' => [
            'name' => 'Стандартная', 'description' => 'Обычное оформление без украшений',
            'header' => '#dbeafe', 'button' => '#165ca7', 'background' => '#a4c9e8',
        ],
        'avant-nouvel-an' => [
            'name' => 'В ожидании Нового года', 'description' => 'Предновогодняя тема с ярмаркой, снежинками и огоньками',
            'header' => '#dbeafe', 'button' => '#165ca7', 'background' => '#a4c9e8',
            'newYearWishes' => true,
        ],
        'nouvel-an' => [
            'name' => 'Париж в полночь', 'description' => 'Новогодняя тема с золотой надписью и салютами над Парижем',
            'header' => '#123457', 'button' => '#124d71', 'background' => '#c0d7e9',
            'newYearWishes' => true,
        ],
    ];

    private const INITIAL = 'nouvel-an';
    public const COLOR = '/^#[0-9a-fA-F]{6}$/D';

    public function catalog(): array
    {
        $state = $this->read();
        $themes = [];
        foreach (self::BUILT_IN + $state['custom'] as $id => $theme) {
            $themes[] = ['id' => $id, 'custom' => isset($state['custom'][$id]), ...$theme];
        }

        return ['active' => $state['active'], 'themes' => $themes];
    }

    // The Inertia version and the initial HTML must use the same snapshot.
    public function active(Request $request): array
    {
        if ($request->attributes->has(self::class)) {
            return $request->attributes->get(self::class);
        }

        $state = $this->read(onlyActive: true);
        $id = $state['active'];
        $palette = $state['custom'][$id] ?? null;
        $theme = [
            'style' => $palette ? 'palette' : $id,
            'newYearWishes' => self::BUILT_IN[$id]['newYearWishes'] ?? false,
        ];
        if ($palette) {
            $theme += [
                'header' => $palette['header'],
                'headerText' => self::foreground($palette['header']),
                'button' => $palette['button'],
                'buttonText' => self::foreground($palette['button']),
                'background' => $palette['background'],
            ];
        }
        $request->attributes->set(self::class, $theme);

        return $theme;
    }

    public function activate(string $id): void
    {
        $this->change(function (array &$state) use ($id) {
            if (!isset(self::BUILT_IN[$id]) && !isset($state['custom'][$id])) {
                throw ValidationException::withMessages(['theme' => 'Тема недоступна. Обновите страницу.']);
            }
            $state['active'] = $id;
        });
    }

    public function save(array $palette, ?string $id = null): void
    {
        $this->change(function (array &$state) use ($palette, $id) {
            if ($id !== null && !isset($state['custom'][$id])) {
                throw ValidationException::withMessages(['theme' => 'Эта тема уже удалена.']);
            }
            foreach (self::BUILT_IN + $state['custom'] as $key => $theme) {
                if ($key !== $id && mb_strtolower($theme['name']) === mb_strtolower($palette['name'])) {
                    throw ValidationException::withMessages(['name' => 'Тема с таким названием уже есть.']);
                }
            }
            $state['custom'][$id ?? (string) Str::uuid()] = $palette;
        });
    }

    public function delete(string $id): void
    {
        $this->change(function (array &$state) use ($id) {
            if ($state['active'] === $id) {
                throw ValidationException::withMessages(['theme' => 'Сначала включите другую тему.']);
            }
            unset($state['custom'][$id]);
        });
    }

    private function path(): string
    {
        return Storage::disk('local')->path('site-themes.json');
    }

    private function read(bool $forUpdate = false, bool $onlyActive = false): array
    {
        $path = $this->path();
        if (!is_file($path)) {
            return ['active' => self::INITIAL, 'custom' => []];
        }

        try {
            $state = json_decode(File::get($path), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($state['custom'] ?? null) || !is_string($state['active'] ?? null)) {
                throw new RuntimeException('Invalid site theme settings.');
            }
            if ($onlyActive) {
                $id = $state['active'];
                $state['custom'] = isset($state['custom'][$id]) ? [$id => $state['custom'][$id]] : [];
            }
            foreach ($state['custom'] as $id => $palette) {
                if (!Str::isUuid($id) || !is_string($palette['name'] ?? null)) {
                    throw new RuntimeException('Invalid site theme.');
                }
                foreach (['header', 'button', 'background'] as $key) {
                    if (!preg_match(self::COLOR, $palette[$key] ?? '')) {
                        throw new RuntimeException('Invalid site theme color.');
                    }
                }
            }
            if (!isset(self::BUILT_IN[$state['active']]) && !isset($state['custom'][$state['active']])) {
                $state['active'] = 'default';
            }

            return $state;
        } catch (Throwable $e) {
            if ($forUpdate) {
                throw $e;
            }
            if (!$onlyActive) {
                report($e);
            }

            return ['active' => 'default', 'custom' => []];
        }
    }

    private function change(callable $edit): void
    {
        try {
            Cache::store('file')->lock('admin:site-themes', 10)->block(3, function () use ($edit) {
                $state = $this->read(forUpdate: true);
                $edit($state);
                $path = $this->path();
                File::ensureDirectoryExists(dirname($path));
                File::replace($path, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 0600);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['theme' => 'Не удалось сохранить темы. Проверьте доступ к файлу настроек.']);
        }
    }

    // Choose the higher contrast of black and white for user-defined backgrounds.
    private static function foreground(string $hex): string
    {
        [$r, $g, $b] = array_map(static function (string $channel) {
            $v = hexdec($channel) / 255;
            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b > 0.179 ? '#000' : '#fff';
    }
}
