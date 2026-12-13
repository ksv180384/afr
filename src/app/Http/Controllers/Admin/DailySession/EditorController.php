<?php

namespace App\Http\Controllers\Admin\DailySession;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DailySession\EditorRequest;
use App\Http\Resources\PaginateResource;
use App\Models\Learning\LearningContentReport;
use App\Models\Learning\LearningMedia;
use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningSessionDialogue;
use App\Services\Learning\ContentEditorService;
use App\Services\Learning\LessonDialogueService;
use App\Services\Learning\MediaLibraryService;
use App\Services\Learning\SessionExportService;
use App\Services\Learning\SessionPackageValidator;
use App\Services\Learning\TopicBackgroundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class EditorController extends Controller
{
    public function sessionToken(EditorRequest $request): JsonResponse
    {
        return response()->json(['token' => $request->session()->token()]);
    }

    public function saveDialogue(EditorRequest $request, int $session, LessonDialogueService $dialogues): JsonResponse
    {
        return response()->json(['dialogue' => $dialogues->save($request->user(), $session, $request->validated())]);
    }

    public function saveDialogueText(EditorRequest $request, int $session, LessonDialogueService $dialogues): JsonResponse
    {
        $input = $request->validate(['text' => 'required|string|max:16000', 'expected_revision' => 'present|nullable|uuid']);
        $text = LessonDialogueService::transcript($input['text']);
        $dialogues->saveTranscript($request->user(), $session, $input['expected_revision'], $text);
        return response()->json(['draft_text' => $text]);
    }

    public function removeAudio(EditorRequest $request, int $session, LessonDialogueService $dialogues): JsonResponse
    {
        $input = $request->validate(['expected_revision' => 'required|uuid']);
        return response()->json($dialogues->removeAudio($request->user(), $session, $input['expected_revision']));
    }

    public function removeAllAudio(EditorRequest $request, LessonDialogueService $dialogues): JsonResponse
    {
        $request->validate(['confirmed' => 'required|accepted']);
        return response()->json($dialogues->removeAudio($request->user()));
    }

    public function renameSession(EditorRequest $request, int $session, \App\Services\Learning\PracticeUrls $urls)
    {
        return response()->json($urls->rename($request->user(), 'session', $session, $request->validated()));
    }

    public function renameUnit(EditorRequest $request, int $unit, \App\Services\Learning\PracticeUrls $urls)
    {
        return response()->json($urls->rename($request->user(), 'unit', $unit, $request->validated()));
    }

    public function uploadUnitBackground(EditorRequest $request, int $unit, TopicBackgroundService $backgrounds): JsonResponse
    {
        $topic = $backgrounds->replace($request->user(), $unit, $request->file('file'));

        return response()->json(['background_url' => $topic->background_url]);
    }

    public function index(EditorRequest $request, ContentEditorService $editor): Response
    {
        $versions = $editor->versions($request->validated());

        return Inertia::render('DailySession/Index', ['authUser' => Helper::getUserData(),
            'versions' => $versions->getCollection()->map(fn ($version) => $editor->versionRow($version)), 'paginate' => [...PaginateResource::make($versions)->resolve(), 'prev_page_url' => $versions->previousPageUrl(), 'next_page_url' => $versions->nextPageUrl()],
            'filters' => $request->validated(), 'levels' => config('daily_practice.levels')]);
    }

    public function imports(EditorRequest $request): Response
    {
        $lessons = LearningSession::query()->whereIn('level', LessonDialogueService::LEVELS)
            ->whereNotNull('payload')->select('id', 'external_id', 'content_title')
            ->withDialoguePresence()
            ->addSelect(['dialogue_revision' => LearningSessionDialogue::select('revision')
                ->whereColumn('session_id', 'learning_sessions.id')])->get();

        return Inertia::render('DailySession/Imports', ['authUser' => Helper::getUserData(), 'dialogueLessons' => $lessons]);
    }

    public function importDialogue(EditorRequest $request, int $session, LessonDialogueService $dialogues): JsonResponse
    {
        $input = $request->validated();
        $lesson = LearningSession::whereIn('level', LessonDialogueService::LEVELS)->whereNotNull('payload')
            ->where('external_id', $input['code'])->findOrFail($session, ['id']);
        $revision = (string) Str::uuid();
        $dialogues->receive($request->user(), $lesson->id, $input['expected_revision'], $revision,
            LessonDialogueService::transcript($input['text']), $request->file('file'), $input['word_starts_ms'], replaceDraft: true);

        return response()->json(['revision' => $revision], 201);
    }

    public function exportDialogueArchive(EditorRequest $request, MediaLibraryService $library): BinaryFileResponse
    {
        $dialogues = LearningSessionDialogue::available()
            ->join('learning_sessions as lesson', 'lesson.id', '=', 'learning_session_dialogues.session_id')
            ->whereIn('lesson.level', LessonDialogueService::LEVELS)->whereNotNull('lesson.payload')
            ->with('media')->orderBy('lesson.external_id')->get(['learning_session_dialogues.*', 'lesson.external_id']);
        abort_if($dialogues->isEmpty(), 404, 'Пока нет готовых диалогов для скачивания.');

        $path = tempnam(sys_get_temp_dir(), 'afr-dialogues-');
        abort_if($path === false, 503, 'Не удалось создать временный архив.');
        $zip = new ZipArchive();
        try {
            abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 503, 'Не удалось открыть ZIP.');
            foreach ($dialogues as $dialogue) {
                $code = $dialogue->external_id;
                $metadata = json_encode($dialogue->only(['text', 'word_starts_ms']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $name = $code.'.'.pathinfo($dialogue->media->path, PATHINFO_EXTENSION);
                abort_unless($zip->addFile($library->file($dialogue->media), $name)
                    && $zip->setCompressionName($name, ZipArchive::CM_STORE)
                    && $zip->addFromString($code.'.json', $metadata), 503, 'Не удалось добавить диалог в архив.');
            }
            abort_unless($zip->close(), 503, 'Не удалось завершить ZIP.');
            clearstatcache(true, $path);
            return response()->download($path, 'dialogues-'.now()->format('Y-m-d').'.zip',
                ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
        } catch (\Throwable $error) {
            unset($zip);
            if (is_file($path)) unlink($path);
            throw $error;
        }
    }

    public function show(EditorRequest $request, int $version, ContentEditorService $editor, SessionPackageValidator $validator, SessionExportService $export): Response
    {
        return Inertia::render('DailySession/Show', ['authUser' => Helper::getUserData(), ...$editor->detail($request->user(), $version, $validator, $export)]);
    }

    public function legacyLesson(EditorRequest $request, int $version, string $action = 'show'): RedirectResponse
    {
        $lesson = LearningSession::query()->where('legacy_content_id', $version)->firstOrFail(['id']);

        return redirect()->route('admin.daily-practice.versions.'.$action, [...$request->query(), 'version' => $lesson->id]);
    }

    public function preview(EditorRequest $request, int $version, ContentEditorService $editor, SessionPackageValidator $validator, SessionExportService $export): Response
    {
        $detail = $editor->detail($request->user(), $version, $validator, $export);

        return Inertia::render('DailySession/Preview', ['authUser' => Helper::getUserData(), 'version' => $detail['version'],
            'audioUrls' => $detail['audioUrls'], 'frame' => $request->boolean('frame'), 'scenario' => $request->validated('scenario', 'session')]);
    }

    public function catalog(EditorRequest $request, ContentEditorService $editor): Response
    {
        return Inertia::render('DailySession/Catalog', ['authUser' => Helper::getUserData(), 'filters' => $request->validated(), ...$editor->catalog($request->validated())]);
    }

    public function reports(EditorRequest $request, ContentEditorService $editor): Response|RedirectResponse
    {
        $query = LearningContentReport::query()->with('session:id,external_id');
        if ($request->filled('status')) {
            $query->where('status', $request->validated('status'));
        }

        $reports = $query->orderByDesc('id')->paginate(20)->withQueryString();
        if ($reports->currentPage() > $reports->lastPage()) {
            return redirect()->to($reports->url($reports->lastPage()));
        }

        $editor->attachReportTasks($reports->getCollection());

        return Inertia::render('DailySession/Reports', ['authUser' => Helper::getUserData(), 'reports' => $reports, 'filters' => $request->validated()]);
    }

    public function storeReport(EditorRequest $request, ContentEditorService $editor): \Illuminate\Http\JsonResponse
    {
        return response()->json($editor->storeReport($request->user(), $request->validated()), 201);
    }

    public function updateReport(EditorRequest $request, int $report, ContentEditorService $editor): \Illuminate\Http\JsonResponse
    {
        return response()->json($editor->updateReport($request->user(), $report, $request->validated()));
    }

    public function deleteReport(EditorRequest $request, int $report): JsonResponse
    {
        $deleted = LearningContentReport::query()->whereKey($report)->delete();
        abort_if($deleted === 0, 404, 'Обращение не найдено.');

        return response()->json(['deleted' => $report]);
    }

    public function media(EditorRequest $request): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('admin.daily-practice.index');
    }

    public function storeMedia(EditorRequest $request, MediaLibraryService $library, ?int $session = null): \Illuminate\Http\JsonResponse
    {
        $code = $session === null ? null : LearningSession::findOrFail($session, ['external_id'])->external_id;
        return response()->json($library->upload($request->user(), $request->file('file'), $code), 201);
    }

    public function approveMedia(EditorRequest $request, string $media, MediaLibraryService $library): \Illuminate\Http\JsonResponse
    {
        return response()->json($library->approve($request->user(), $media));
    }

    public function mediaFile(EditorRequest $request, string $media, MediaLibraryService $library): \Symfony\Component\HttpFoundation\Response
    {
        $asset = LearningMedia::query()->findOrFail($media);

        $path = $library->file($asset);
        $headers = ['Content-Type' => $asset->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('download')) {
            $dialogue = LearningSessionDialogue::where('media_id', $media)->first();
            if ($dialogue) {
                $metadata = json_encode($dialogue->only(['text', 'word_starts_ms']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if ($asset->mime_type === 'audio/mpeg') {
                    // ID3v2.3 private frame. The audio itself is kept byte for byte.
                    $payload = "afr.dialogue\0".$metadata;
                    $frame = 'PRIV'.pack('N', strlen($payload))."\0\0".$payload;
                    $n = strlen($frame);
                    $header = "ID3\x03\0\0".pack('C4', ($n >> 21) & 127, ($n >> 14) & 127, ($n >> 7) & 127, $n & 127);
                    return response()->streamDownload(static function () use ($path, $header, $frame) {
                        echo $header.$frame;
                        readfile($path);
                    }, basename($path), $headers);
                }
                if ($asset->mime_type !== 'audio/wav') {
                    return response()->download($path, basename($path), $headers);
                }
                $size = strlen($metadata);
                $chunk = 'afrt'.pack('V', $size).$metadata.str_repeat("\0", $size % 2);
                return response()->streamDownload(static function () use ($path, $chunk) {
                    $stream = fopen($path, 'rb');
                    echo 'RIFF'.pack('V', filesize($path) - 8 + strlen($chunk));
                    fseek($stream, 8);
                    fpassthru($stream);
                    fclose($stream);
                    echo $chunk;
                }, basename($path), $headers);
            }
            return response()->download($path, basename($path), $headers);
        }
        return response()->file($path, $headers)
            ->setContentDisposition('inline', basename($asset->path));
    }
}
