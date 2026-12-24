<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\FeedbackProject;
use HafizRuslan\Feedbacks\Models\FeedbackTicket;
use HafizRuslan\Feedbacks\Models\FeedbackTicketProject;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use HafizRuslan\Feedbacks\Support\ProjectLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index($websiteId)
    {
        return response()->json(['data' => $this->website($websiteId)->projects()->get()]);
    }

    public function store(Request $request, $websiteId)
    {
        $website = $this->website($websiteId);
        $project = $website->projects()->create($this->validated($request, $website));

        return response()->json(['message' => __('Record successfully created.'), 'data' => $project], 201);
    }

    public function update(Request $request, $websiteId, $id)
    {
        $website = $this->website($websiteId);
        $project = $this->orNotFound($website->projects()->find($id));
        $project->update($this->validated($request, $website, $project));

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $project]);
    }

    public function destroy($websiteId, $id)
    {
        $project = $this->orNotFound($this->website($websiteId)->projects()->find($id));

        $inUse = FeedbackTicketProject::where('project_id', $project->id)
            ->whereHas('ticket', fn ($q) => $q->whereIn('stage', FeedbackTicket::OPEN_STAGES))
            ->value('ticket_id');

        if ($inUse) {
            return response()->json(['message' => __('Open ticket #:id uses this project. Finish or cancel it first.', ['id' => $inUse])], 422);
        }

        $project->delete();

        return $this->deleted();
    }

    public function folders(Request $request)
    {
        return response()->json(['data' => DB::table('feedback_local_folders')
            ->where('user_id', $request->user()->id)
            ->orderBy('folder')->orderBy('subfolder')
            ->get(['folder', 'subfolder', 'repository', 'local_path', 'type', 'stack', 'scanned_at'])]);
    }

    /** Replaces the owner's list with what the scan on their computer found. */
    public function syncFolders(Request $request)
    {
        $data = $request->validate([
            'folders'              => ['required', 'array', 'max:500'],
            'folders.*.folder'     => ['required', 'string', 'max:120', FeedbackProject::FOLDER_RULE],
            'folders.*.subfolder'  => ['nullable', 'string', 'max:160', FeedbackProject::SUBFOLDER_RULE],
            'folders.*.repository' => ['nullable', 'string', 'max:140', ProjectLocation::REPOSITORY_RULE],
            'folders.*.local_path' => ['nullable', 'string', 'max:255', ProjectLocation::PATH_RULE],
            'folders.*.type'       => ['required', Rule::in(FeedbackProject::TYPES)],
            'folders.*.stack'      => ['nullable', 'string', 'max:40'],
        ]);

        $userId = $request->user()->id;
        $rows = collect($data['folders'])->map(fn ($f) => [
            'user_id'    => $userId,
            'folder'     => $f['folder'],
            'subfolder'  => $f['subfolder'] ?? '',
            'repository' => $f['repository'] ?? null,
            'local_path' => $f['local_path'] ?? null,
            'type'       => $f['type'],
            'stack'      => $f['stack'] ?? null,
            'scanned_at' => now(),
        ])->unique(fn ($f) => $f['folder'].'/'.$f['subfolder'])->values();

        DB::transaction(function () use ($userId, $rows) {
            DB::table('feedback_local_folders')->where('user_id', $userId)->delete();
            DB::table('feedback_local_folders')->insert($rows->all());
        });

        return $this->folders($request);
    }

    private function website($id): FeedbackWebsite
    {
        return $this->orNotFound(FeedbackWebsite::ownedBy()->find($id));
    }

    private function validated(Request $request, FeedbackWebsite $website, ?FeedbackProject $project = null): array
    {
        $request->merge(['subfolder' => trim((string) $request->input('subfolder'), '/')]);

        // Left out of the request means unchanged, so an older client can't clear them.
        foreach (['repository', 'local_path'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => $field === 'repository' ? ProjectLocation::repository($request->input($field)) : ProjectLocation::path($request->input($field))]);
            }
        }

        // The folder name always follows the full path.
        if (is_string($request->input('local_path'))) {
            $request->merge(['folder' => ProjectLocation::folder($request->input('local_path'))]);
        }

        $data = $request->validate([
            'name'   => ['required', 'string', 'max:120'],
            'type'   => ['required', Rule::in(FeedbackProject::TYPES)],
            'folder' => ['required', 'string', 'max:120', FeedbackProject::FOLDER_RULE,
                Rule::unique('feedback_projects')->where('website_id', $website->id)
                    ->where('subfolder', (string) $request->input('subfolder'))->ignore($project?->id)],
            'subfolder'    => ['nullable', 'string', 'max:160', FeedbackProject::SUBFOLDER_RULE],
            'repository'   => ['sometimes', 'nullable', 'string', 'max:140', ProjectLocation::REPOSITORY_RULE],
            'local_path'   => ['sometimes', 'nullable', 'string', 'max:255', ProjectLocation::PATH_RULE],
            'stack'        => ['nullable', 'string', 'max:40'],
            'deploy_order' => ['nullable', 'integer', 'between:1,999'],
        ], [
            'folder.unique'    => __('This folder is already in the system.'),
            'folder.regex'     => __('The folder name can only use letters, numbers, spaces, dots, dashes and underscores.'),
            'repository.regex' => __('Enter a GitHub repository, such as https://github.com/owner/name.'),
            'local_path.regex' => __('Enter the full path, such as /home/me/app or C:\\Projects\\app.'),
        ]);

        $data['subfolder'] ??= '';
        $data['deploy_order'] ??= FeedbackProject::DEPLOY_ORDER[$data['type']];

        return $data;
    }
}
