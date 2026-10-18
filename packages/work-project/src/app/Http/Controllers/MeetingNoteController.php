<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use HafizRuslan\WorkProject\app\Models\Project;
use HafizRuslan\WorkProject\app\Models\MeetingNote;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class MeetingNoteController extends Controller
{
    public function index(Project $project)
    {
        $notes = $project->notes()->with('creator')->orderBy('created_at', 'desc')->get();
        return response()->json(['data' => $notes]);
    }

    public function search(Request $request)
    {
        $keyword = $request->input('q');
        $projectId = $request->input('project_id');

        $query = MeetingNote::with(['project', 'creator']);

        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        if ($keyword) {
            $query->where(function($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                  ->orWhere('content', 'like', "%{$keyword}%")
                  ->orWhere('ai_summary', 'like', "%{$keyword}%");
            });
        }

        $notes = $query->orderBy('created_at', 'desc')->get();

        return response()->json(['data' => $notes]);
    }

    public function store(Request $request, Project $project)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'file' => 'required|file|mimes:pdf,txt,md,csv|max:10240', // 10MB max
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $filePath = $file->store('meeting_notes', 'local'); // Or public/s3
        
        $text = '';
        try {
            if ($extension === 'pdf') {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($file->getPathname());
                $text = $pdf->getText();
            } else {
                $text = file_get_contents($file->getPathname());
            }
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to extract text from file.'], 500);
        }

        // Clean text to avoid huge payloads
        $text = mb_substr($text, 0, 30000); // limit to 30k chars for safety

        // Call Gemini AI
        $apiKey = env('GOOGLE_AI_STUDIO_KEY');
        $model = env('GOOGLE_AI_STUDIO_MODEL', 'gemini-1.5-flash');
        $aiSummary = '';

        if ($apiKey && $text) {
            try {
                $response = Http::withHeaders([
                    'Content-Type' => 'application/json',
                ])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => "Please summarize the following meeting notes and extract key action items. Format as Markdown.\n\n" . $text]
                            ]
                        ]
                    ]
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    $aiSummary = $data['candidates'][0]['content']['parts'][0]['text'] ?? 'Could not generate summary.';
                } else {
                    $aiSummary = "AI Error: " . $response->body();
                }
            } catch (\Exception $e) {
                $aiSummary = "AI Error: " . $e->getMessage();
            }
        }

        $note = $project->notes()->create([
            'created_by' => auth()->id(),
            'title' => $request->title,
            'content' => $text,
            'ai_summary' => $aiSummary,
            'file_path' => $filePath,
        ]);

        return response()->json([
            'message' => __('Meeting note uploaded and processed.'),
            'data' => $note->load('creator'),
        ]);
    }

    public function destroy(Project $project, $noteId)
    {
        $note = $project->notes()->where('id', $noteId)->first();
        if (!$note) {
            return response()->json(['message' => __('Note not found.')], 404);
        }
        $note->delete();
        return response()->json(['message' => __('Note successfully deleted.')]);
    }
}
