<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\FeedbackTicket;
use HafizRuslan\Feedbacks\Models\FeedbackTicketProject;
use HafizRuslan\Feedbacks\Support\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The projects one ticket changes: which ones, their branch, tested commit, and deploy. */
class TicketProjectController extends Controller
{
    /** Sets which projects the ticket changes. Rows that stay keep their branch and test result. */
    public function sync(Request $request, $id)
    {
        $data = $request->validate(['project_ids' => ['present', 'array'], 'project_ids.*' => ['integer']]);

        return $this->locked($id, function (FeedbackTicket $ticket) use ($request, $data) {
            $this->ensure(in_array($ticket->stage, ['analyze', 'fix'], true), __('Projects can only change while the ticket is in Analyze or Possible fix.'));

            $projects = $ticket->website->projects()->whereIn('id', $data['project_ids'])->get();
            $this->ensure($projects->count() === count(array_unique($data['project_ids'])), __('Choose projects from this ticket\'s system.'));

            $ticket->projects()->where(fn ($q) => $q->whereNull('project_id')->orWhereNotIn('project_id', $projects->modelKeys()))->delete();

            foreach ($projects as $project) {
                $ticket->projects()->updateOrCreate(['project_id' => $project->id], $project->only(['name', 'type', 'folder', 'subfolder', 'repository', 'local_path', 'deploy_order']));
            }

            $ticket->log(Actor::of($request), 'projects', $projects->pluck('name')->join(', ') ?: null);
        });
    }

    /** Records the branch, commit and test result. A new commit needs a new test result and a new confirmation. */
    public function update(Request $request, $id, $rowId)
    {
        $data = $request->validate([
            'branch'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'commit_sha'  => ['sometimes', 'nullable', 'regex:/\A[0-9a-f]{40}\z/'],
            'test_status' => ['sometimes', 'nullable', Rule::in(['passed', 'failed'])],
            'test_notes'  => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        return $this->locked($id, function (FeedbackTicket $ticket) use ($request, $data, $rowId) {
            $row = $this->row($ticket, $rowId);
            $this->ensure(in_array($ticket->stage, ['fix', 'test', 'ready'], true), __('Branches and tests can only change between Possible fix and Ready to deploy.'));
            $this->ensure(!$row->deployed_at, __(':name is already deployed. Move the ticket back to Possible fix first.', ['name' => $row->name]));

            $row->fill($data);

            if ($row->isDirty(['branch', 'commit_sha']) && !array_key_exists('test_status', $data)) {
                $row->test_status = null;
            }

            $changed = array_keys($row->getDirty());
            if (!$changed) {
                return;
            }

            $row->save();
            $ticket->log(Actor::of($request), 'project_updated', $row->name, ['meta' => ['fields' => $changed, 'commit' => $row->commit_sha, 'test_status' => $row->test_status]]);

            if (array_intersect($changed, ['branch', 'commit_sha', 'test_status'])) {
                $ticket->withdrawConfirmation(Actor::of($request));
            }
        });
    }

    /** Called right after one project was deployed. Refused unless it is the confirmed commit, in order. */
    public function deployed(Request $request, $id, $rowId)
    {
        $data = $request->validate(['commit_sha' => ['required', 'regex:/\A[0-9a-f]{40}\z/']]);

        return $this->locked($id, function (FeedbackTicket $ticket) use ($request, $data, $rowId) {
            $row = $this->row($ticket, $rowId);
            $this->ensure($ticket->stage === 'ready' && $ticket->deploy_confirmed_at, __('The owner has not confirmed the deploy. Confirm it in Trackify first.'));
            $this->ensure($row->confirmed_sha === $data['commit_sha'], __('That is not the commit the owner confirmed for :name.', ['name' => $row->name]));
            $this->ensure(!$row->deployed_at, __(':name is already deployed.', ['name' => $row->name]));

            $next = $ticket->projects()->whereNull('deployed_at')->first();
            $this->ensure($next->is($row), __(':name has to be deployed first.', ['name' => $next->name]));

            $actor = Actor::of($request);
            $row->update(['deployed_at' => now()]);
            $ticket->log($actor, 'project_deployed', $row->name, ['meta' => ['commit' => $row->confirmed_sha, 'mobile' => $row->type === 'mobile']]);

            if ($ticket->projects()->whereNull('deployed_at')->doesntExist()) {
                $ticket->update(['stage' => 'deployed', 'deployed_at' => now()]);
                $ticket->log($actor, 'stage', null, ['from_stage' => 'ready', 'to_stage' => 'deployed']);
            }
        });
    }

    /** A mobile build is live in the store (or handed to its users). */
    public function released(Request $request, $id, $rowId)
    {
        return $this->locked($id, function (FeedbackTicket $ticket) use ($request, $rowId) {
            $row = $this->row($ticket, $rowId);
            $this->ensure($row->type === 'mobile' && $row->deployed_at, __('Only a submitted mobile build can be marked released.'));

            if (!$row->released_at) {
                $row->update(['released_at' => now()]);
                $ticket->log(Actor::of($request), 'project_released', $row->name);
            }
        });
    }

    private function locked($id, callable $work)
    {
        $ticket = DB::transaction(function () use ($id, $work) {
            $ticket = $this->orNotFound(FeedbackTicket::ownedBy()->lockForUpdate()->find($id));
            $work($ticket);

            return $ticket;
        });

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $ticket->refresh()->present()]);
    }

    private function row(FeedbackTicket $ticket, $rowId): FeedbackTicketProject
    {
        return $this->orNotFound($ticket->projects()->find($rowId));
    }

    private function ensure(bool $ok, string $message): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['projects' => $message]);
        }
    }
}
