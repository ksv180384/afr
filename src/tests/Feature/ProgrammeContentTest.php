<?php

use App\Services\Learning\SessionPackageValidator;
use App\Services\Learning\Validation\CanonicalJson;
use Database\Seeders\Learning\LearningLevelSeeder;

beforeEach(function () {
    if (!is_file(config('daily_practice.content_path').'/programme/map.v1.json')) $this->markTestSkipped('Local learning bank is not installed.');
    $this->seed(LearningLevelSeeder::class);
});

function programmeFirstPackage(): array
{
    return json_decode(file_get_contents((config('daily_practice.content_path').'/programme/packages/PRE_A1/PRE_A1-U01.v1.json')), true, 512, JSON_THROW_ON_ERROR);
}

it('keeps the extensible programme map separate from prepared and published sessions', function () {
    $map = json_decode(file_get_contents((config('daily_practice.content_path').'/programme/map.v1.json')), true);
    expect($map['status'])->toBe('authoring_plan')->and($map['levels'])->toHaveCount(7);
    expect($map['target_sessions'])->toBe(array_sum(array_column($map['levels'], 'target_sessions')));
    foreach ($map['levels'] as $level) {
        expect(count($level['units']))->toBeGreaterThanOrEqual(20);
        expect(count($level['checkpoint_session_ids']))->toBeGreaterThanOrEqual(4);
        $ids = [];
        foreach ($level['units'] as $unit) {
            expect($unit['sessions'])->not->toBeEmpty()->and($unit['vocabulary_plan'])->not->toBeEmpty();
            foreach ($unit['sessions'] as $session) {
                expect($session['status'])->toBe('planned');
                foreach ($session['prerequisite_ids'] as $id) {
                    expect($ids)->toContain($id);
                }
                $ids[] = $session['id'];
            }
        }
        expect($ids)->toHaveCount($level['target_sessions']);
        expect(array_unique($ids))->toHaveCount(count($ids));
        foreach ($level['checkpoint_session_ids'] as $checkpoint) {
            expect($ids)->toContain($checkpoint);
        }
    }
});

it('validates the first five-session authored package and preserves the original two snapshots', function () {
    $package = programmeFirstPackage();
    $report = app(SessionPackageValidator::class)->validate(CanonicalJson::encode($package));
    expect($report->toArray()['errors'])->toBe([]);
    expect($package['sessions'])->toHaveCount(5);
    $samples = json_decode(file_get_contents(resource_path('practice/templates/pre-a1-u01-examples.json')), true);
    expect(array_column(array_slice($package['sessions'], 0, 2), 'id'))->toBe(array_column($samples['sessions'], 'id'));
    foreach ($package['sessions'] as $session) {
        expect(count($session['tasks']))->toBeGreaterThanOrEqual(config('daily_practice.session.min_tasks'))->toBeLessThanOrEqual(config('daily_practice.session.max_tasks'));
        foreach ($session['vocabulary'] as $word) {
            expect($word['review_items'])->not->toBeEmpty();
        }
    }
});

it('offers every first-unit goal on two distinct sessions with vocabulary and another skill', function () {
    $coverage = [];
    foreach (programmeFirstPackage()['sessions'] as $session) {
        foreach ($session['tasks'] as $task) {
            foreach ($task['objective_ids'] as $id) {
                $coverage[$id]['tasks'][$session['id'].':'.$task['id']] = true;
                $coverage[$id]['sessions'][$session['id']] = true;
                $coverage[$id]['skills'][$task['skill']] = true;
            }
        }
    }
    foreach ($coverage as $id => $goal) {
        expect(count($goal['tasks']), $id)->toBeGreaterThanOrEqual(2);
        expect(count($goal['sessions']), $id)->toBeGreaterThanOrEqual(2);
        expect(array_keys($goal['skills']), $id)->toContain('vocabulary');
        expect(count($goal['skills']), $id)->toBeGreaterThanOrEqual(2);
    }
});
it('reports planned and prepared content separately without publishing or creating learner state', function () {
    $this->withoutMockingConsoleOutput();
    expect(\Illuminate\Support\Facades\Artisan::call('daily-practice:content-status', ['--json' => true]))->toBe(1);
    $report = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);
    $map = json_decode(file_get_contents((config('daily_practice.content_path').'/programme/map.v1.json')), true);
    $prepared = [];
    foreach ($map['levels'] as $level) {
        foreach ($level['units'] as $unit) {
            $path = (config('daily_practice.content_path').'/programme/'.$unit['package_path']);
            if (is_file($path)) {
                foreach (json_decode(file_get_contents($path), true)['sessions'] as $session) {
                    if ($session['level'] === $level['code'] && $session['unit_id'] === $unit['id']) {
                        $prepared[$session['id']] = true;
                    }
                }
            }
        }
    }
    expect($report['stage_17_complete'])->toBeFalse()->and($report['target_sessions'])->toBe(array_sum(array_column($map['levels'], 'target_sessions')))->and($report['file_sessions'])->toBe(count($prepared))
        ->and($report['machine_valid_sessions'])->toBeGreaterThanOrEqual(5)->toBeLessThanOrEqual(count($prepared))
        ->and($report['authoring_remaining'])->toBe($report['target_sessions'] - $report['machine_valid_sessions'])->and($report['db_published_sessions'])->toBe(0);
    expect(\App\Models\Learning\LearningSession::count())->toBe(0)->and(\App\Models\Learning\LearningRun::count())->toBe(0);
});


it('keeps individual letters and spelling drills out of every active course exercise', function () {
    $root = config('daily_practice.content_path').'/programme/';
    $map = json_decode(file_get_contents($root.'map.v1.json'), true, 512, JSON_THROW_ON_ERROR);
    $forbidden = '~(?:letter-name|request-spelling|letter-[a-z](?![a-z])|épel|алфавит|букв(?:а|ы|у|е|ой|ам|ами|ах)?\b)~iu';
    foreach ($map['levels'] as $level) {
        foreach ($level['units'] as $unit) {
            $package = json_decode(file_get_contents($root.$unit['package_path']), true, 512, JSON_THROW_ON_ERROR);
            foreach ($package['sessions'] as $session) {
                $exercises = [...$session['tasks'], ...($session['training_tasks']['recall'] ?? []), ...($session['training_tasks']['dialogue'] ?? [])];
                foreach ($session['vocabulary'] as $word) {
                    expect(preg_match($forbidden, $word['lexeme_key']), $session['id'].' '.$word['id'])->toBe(0);
                    $exercises = [...$exercises, ...($word['review_items'] ?? [])];
                }
                foreach ($exercises as $exercise) {
                    $json = json_encode($exercise, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    expect(preg_match($forbidden, $json), $session['id'].' '.$exercise['id'])->toBe(0);
                    foreach (['choices', 'left_items', 'right_items'] as $field) {
                        foreach ($exercise[$field] ?? [] as $item) {
                            if (($item['text_lang'] ?? null) === 'fr') {
                                expect(preg_match('~^[B-HJ-Z]$|^[A-Z](?:[ ,;—-]+[A-Z])+$~u', trim($item['text'])), $session['id'].' '.$exercise['id'])->toBe(0);
                            }
                        }
                    }
                }
            }
        }
    }
});


it('grades every matching card and keeps the programme task counts aligned with authored lessons', function () {
    $root = config('daily_practice.content_path').'/programme/';
    $map = json_decode(file_get_contents($root.'map.v1.json'), true, 512, JSON_THROW_ON_ERROR);
    $checker = app(App\Services\Learning\AnswerChecker::class);
    foreach ($map['levels'] as $level) {
        foreach ($level['units'] as $unit) {
            $package = json_decode(file_get_contents($root.$unit['package_path']), true, 512, JSON_THROW_ON_ERROR);
            $planned = array_column($unit['sessions'], 'planned_task_count', 'id');
            foreach ($package['sessions'] as $session) {
                if (! in_array($level['code'], ['C1', 'C2'], true)) {
                    $this->assertSame(count($session['tasks']), $planned[$session['id']], $session['id']);
                }
                $tasks = [...$session['tasks'], ...($session['training_tasks']['recall'] ?? []), ...($session['training_tasks']['dialogue'] ?? [])];
                foreach ($tasks as $task) {
                    if ($task['type'] !== 'matching_pairs') continue;
                    $label = $session['id'].' '.$task['id'];
                    foreach (['left_items', 'right_items'] as $side) {
                        $texts = array_map(fn ($item) => mb_strtolower(trim($item['text'])), $task[$side]);
                        $this->assertCount(count($texts), array_unique($texts), $label);
                    }
                    $answer = ['pairs' => array_map(fn ($p) => ['left_id' => $p['left_id'], 'right_id' => $p['right_id']], $task['correct_pairs'])];
                    $this->assertTrue($checker->check($task, $answer, 1)->correct, $label);
                    foreach (range(0, count($answer['pairs']) - 2) as $index) {
                        $wrong = $answer;
                        [$wrong['pairs'][$index]['right_id'], $wrong['pairs'][$index + 1]['right_id']] =
                            [$wrong['pairs'][$index + 1]['right_id'], $wrong['pairs'][$index]['right_id']];
                        $result = $checker->check($task, $wrong, 1);
                        $this->assertFalse($result->correct, $label);
                        $this->assertCount(count($answer['pairs']) - 2, array_filter($result->pairs, fn ($pair) => $pair['correct']), $label);
                    }
                }
            }
        }
    }
});
