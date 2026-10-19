<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\WorkProject\app\Jobs\SummarizeMeetingNote;
use HafizRuslan\WorkProject\app\Models\MeetingNote;
use HafizRuslan\WorkProject\app\Models\Project;
use HafizRuslan\WorkProject\app\Services\MeetingNoteSummarizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser as PdfParser;

class MeetingNoteController extends Controller
{
    // Keep the stored text (and the AI prompt) to a sane size.
    private const MAX_TEXT_LENGTH = 30000;

    // Listing columns: the full extracted text is only returned by show(). file_path stays hidden but drives has_file.
    private const LIST_COLUMNS = ['id', 'project_id', 'created_by', 'title', 'ai_summary', 'summary_status', 'file_path', 'created_at', 'updated_at'];

    public function index(Project $project)
    {
        abort_unless($project->isAccessibleBy(request()->user()), 404);

        $notes = $project->notes()
            ->with('creator:id,name')
            ->latest()
            ->get(self::LIST_COLUMNS);

        return response()->json(['data' => $notes]);
    }

    public function show(Project $project, $noteId)
    {
        abort_unless($project->isAccessibleBy(request()->user()), 404);

        $note = $project->notes()->with('creator:id,name')->find($noteId);

        if (!$note) {
            return $this->notFound(__('Note not found.'));
        }

        return response()->json(['data' => $note]);
    }

    public function search(Request $request)
    {
        $keyword = $request->input('q');
        $projectId = $request->input('project_id');

        $notes = MeetingNote::query()
            ->with(['project:id,name,company', 'creator:id,name'])
            ->whereIn('project_id', Project::accessibleBy($request->user())->select('id'))
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when($keyword, function ($query) use ($keyword) {
                $query->where(fn ($query) => $query
                    ->where('title', 'like', "%{$keyword}%")
                    ->orWhere('content', 'like', "%{$keyword}%")
                    ->orWhere('ai_summary', 'like', "%{$keyword}%"));
            })
            ->latest()
            ->limit(100)
            ->get(self::LIST_COLUMNS);

        return response()->json(['data' => $notes]);
    }

    public function store(Request $request, Project $project, MeetingNoteSummarizer $summarizer)
    {
        abort_unless($project->isAccessibleBy($request->user()), 404);

        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file'  => ['required', 'file', 'mimes:pdf,txt,md,csv', 'max:10240'], // 10MB
        ]);

        $file = $request->file('file');

        try {
            $text = strtolower($file->getClientOriginalExtension()) === 'pdf'
                ? (new PdfParser())->parseFile($file->getPathname())->getText()
                : file_get_contents($file->getPathname());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('Failed to extract text from file.')], 422);
        }

        $text = trim(mb_substr(mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8'), 0, self::MAX_TEXT_LENGTH));

        if ($text === '') {
            return response()->json(['message' => __('The file does not contain any readable text.')], 422);
        }

        $note = $project->notes()->create([
            'created_by'     => $request->user()->id,
            'title'          => $request->input('title'),
            'content'        => $text,
            'summary_status' => $summarizer->isEnabled() ? MeetingNote::SUMMARY_PENDING : null,
            'file_path'      => $file->store('meeting_notes', MeetingNote::DISK),
        ]);

        if ($summarizer->isEnabled()) {
            SummarizeMeetingNote::dispatch($note);
        }

        // On the sync queue the summary is already there; on a real queue it is still pending.
        $note->refresh()->load('creator:id,name');

        return response()->json([
            'message' => match ($note->summary_status) {
                MeetingNote::SUMMARY_PENDING => __('Meeting note uploaded. The AI summary will appear shortly.'),
                MeetingNote::SUMMARY_FAILED  => __('Meeting note uploaded, but the AI summary could not be generated.'),
                default                      => __('Meeting note uploaded and processed.'),
            },
            'ai_enabled' => $summarizer->isEnabled(),
            'data'       => $note,
        ], 201);
    }

    public function summarize(Project $project, $noteId, MeetingNoteSummarizer $summarizer)
    {
        abort_unless($project->isAccessibleBy(request()->user()), 404);

        $note = $project->notes()->find($noteId);

        if (!$note) {
            return $this->notFound(__('Note not found.'));
        }

        if (!$summarizer->isEnabled()) {
            return response()->json(['message' => __('AI summary is not configured on the server.')], 422);
        }

        $note->update(['summary_status' => MeetingNote::SUMMARY_PENDING]);
        SummarizeMeetingNote::dispatch($note);
        $note->refresh()->load('creator:id,name');

        return match ($note->summary_status) {
            MeetingNote::SUMMARY_DONE   => response()->json(['message' => __('Summary regenerated.'), 'data' => $note]),
            MeetingNote::SUMMARY_FAILED => response()->json(['message' => __('The AI summary could not be generated. Please try again later.'), 'data' => $note], 502),
            default                     => response()->json(['message' => __('Generating a new summary.'), 'data' => $note], 202),
        };
    }

    public function download(Project $project, $noteId)
    {
        abort_unless($project->isAccessibleBy(request()->user()), 404);

        $note = $project->notes()->find($noteId);

        if (!$note || !$note->file_path || !Storage::disk(MeetingNote::DISK)->exists($note->file_path)) {
            return $this->notFound(__('File not found.'));
        }

        $extension = pathinfo($note->file_path, PATHINFO_EXTENSION);

        return Storage::disk(MeetingNote::DISK)->download($note->file_path, \Str::slug($note->title).'.'.$extension);
    }

    public function destroy(Project $project, $noteId)
    {
        abort_unless($project->isAccessibleBy(request()->user()), 404);

        $note = $project->notes()->find($noteId);

        if (!$note) {
            return $this->notFound(__('Note not found.'));
        }

        $note->delete();

        return response()->json(['message' => __('Note successfully deleted.')]);
    }
}
