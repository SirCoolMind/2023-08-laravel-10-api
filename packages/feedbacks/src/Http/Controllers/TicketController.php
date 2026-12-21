<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackTicket;
use HafizRuslan\Feedbacks\Support\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller
{
    private const EDITABLE = ['title', 'description', 'priority', 'analysis', 'fix_plan', 'branch', 'test_status', 'test_notes', 'deploy_ref'];

    public function index(Request $request)
    {
        $search = $request->input('q');
        $stage = $request->input('stage');

        $records = FeedbackTicket::ownedBy()
            ->with('website:id,name,url')
            ->withCount('feedbacks')
            ->when($request->input('website_id'), fn ($q, $id) => $q->where('website_id', $id))
            ->when($stage === 'open', fn ($q) => $q->whereIn('stage', FeedbackTicket::OPEN_STAGES))
            ->when($stage && $stage !== 'open', fn ($q) => $q->where('stage', $stage))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('branch', 'like', "%{$search}%")))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderByDesc('updated_at')
            ->paginate($this->perPage(100));

        return response()->json($records);
    }

    public function show($id)
    {
        return response()->json(['data' => $this->present($this->find($id))]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'feedback_ids'   => ['required', 'array', 'min:1'],
            'feedback_ids.*' => ['integer'],
            'title'          => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string', 'max:10000'],
            'priority'       => ['nullable', Rule::in(FeedbackTicket::PRIORITIES)],
        ]);

        $feedbacks = $this->ownedFeedbacks($data['feedback_ids']);
        $websiteIds = $feedbacks->pluck('website_id')->unique();

        if ($websiteIds->count() > 1) {
            throw ValidationException::withMessages(['feedback_ids' => __('All feedback in a ticket must come from the same website.')]);
        }

        $actor = Actor::of($request);

        $ticket = DB::transaction(function () use ($data, $feedbacks, $websiteIds, $actor, $request) {
            $ticket = FeedbackTicket::create([
                'user_id'     => $request->user()->id,
                'website_id'  => $websiteIds->first(),
                'title'       => $data['title'],
                'description' => $data['description'] ?? null,
                'priority'    => $data['priority'] ?? 'normal',
            ]);

            $this->link($ticket, $feedbacks);
            $ticket->log($actor, 'created', null, ['to_stage' => 'analyze', 'meta' => ['feedback_ids' => $feedbacks->pluck('id')->all()]]);

            return $ticket;
        });

        return response()->json(['message' => __('Record successfully created.'), 'data' => $this->present($ticket)], 201);
    }

    public function update(Request $request, $id)
    {
        $ticket = $this->find($id);

        $data = $request->validate([
            'title'       => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'priority'    => ['sometimes', Rule::in(FeedbackTicket::PRIORITIES)],
            'analysis'    => ['sometimes', 'nullable', 'string', 'max:20000'],
            'fix_plan'    => ['sometimes', 'nullable', 'string', 'max:20000'],
            'branch'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'test_status' => ['sometimes', 'nullable', Rule::in(['passed', 'failed'])],
            'test_notes'  => ['sometimes', 'nullable', 'string', 'max:20000'],
            'deploy_ref'  => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $ticket->fill(array_intersect_key($data, array_flip(self::EDITABLE)));
        $changed = array_keys($ticket->getDirty());

        if ($changed) {
            $ticket->save();
            $ticket->log(Actor::of($request), 'updated', null, ['meta' => ['fields' => $changed]]);
        }

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $this->present($ticket)]);
    }

    public function stage(Request $request, $id)
    {
        $ticket = $this->find($id);

        $data = $request->validate([
            'stage' => ['required', Rule::in(FeedbackTicket::STAGES)],
            'note'  => ['nullable', 'string', 'max:5000'],
        ]);

        $to = $data['stage'];
        $from = $ticket->stage;

        if (!$ticket->canMoveTo($to)) {
            return $this->rejected(__("A ticket can't move from :from to :to.", ['from' => $from, 'to' => $to]), FeedbackTicket::TRANSITIONS[$from]);
        }

        if ($to === 'ready' && $ticket->test_status !== 'passed') {
            return $this->rejected(__('Record passing tests (test_status = passed) before marking the ticket ready to deploy.'));
        }

        if ($to === 'deployed' && !$ticket->deploy_confirmed_at) {
            return $this->rejected(__('The owner has not confirmed the deploy. Confirm it in Trackify first.'));
        }

        $actor = Actor::of($request);
        $note = $data['note'] ?? null;

        DB::transaction(function () use ($ticket, $from, $to, $actor, $note) {
            $changes = ['stage' => $to];

            if (in_array($to, ['analyze', 'fix'], true)) {
                $changes['deploy_confirmed_at'] = null;
                $changes['closed_at'] = null;
            }
            if ($to === 'fix') {
                $changes['test_status'] = null; // a new fix has to pass its tests again
            }
            if ($to === 'deployed') {
                $changes['deployed_at'] = now();
            }
            if (in_array($to, ['closed', 'cancelled'], true)) {
                $changes['closed_at'] = now();
            }

            $ticket->update($changes);
            $ticket->log($actor, 'stage', $note, ['from_stage' => $from, 'to_stage' => $to]);

            $feedbacks = $ticket->feedbacks()->get();

            if ($to === 'closed') {
                $feedbacks->each->close('resolved', $note ?? __('Fixed in ticket #:id.', ['id' => $ticket->id]));
            } elseif ($to === 'cancelled') {
                $feedbacks->each->close('dismissed', $note ?? __('Ticket #:id was cancelled.', ['id' => $ticket->id]));
            } elseif (in_array($from, ['closed', 'cancelled'], true)) {
                $feedbacks->each->reopen();
            }
        });

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $this->present($ticket)]);
    }

    /** Only the owner can confirm a deploy, never the Claude Code fixer token. */
    public function confirmDeploy(Request $request, $id)
    {
        $ticket = $this->find($id);

        if (Actor::of($request) !== Actor::OWNER) {
            return response()->json(['message' => __('Only the owner can confirm a deploy, from Trackify.')], 403);
        }

        if ($ticket->stage !== 'ready') {
            return $this->rejected(__('Only a ticket that is ready to deploy can be confirmed.'));
        }

        $ticket->update(['deploy_confirmed_at' => now()]);
        $ticket->log(Actor::OWNER, 'deploy_confirmed', $request->input('note'));

        return response()->json(['message' => __('Deploy confirmed.'), 'data' => $this->present($ticket)]);
    }

    public function revokeDeploy(Request $request, $id)
    {
        $ticket = $this->find($id);

        if ($ticket->deploy_confirmed_at && $ticket->stage === 'ready') {
            $ticket->update(['deploy_confirmed_at' => null]);
            $ticket->log(Actor::of($request), 'deploy_revoked', $request->input('note'));
        }

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $this->present($ticket)]);
    }

    public function note(Request $request, $id)
    {
        $ticket = $this->find($id);

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $ticket->log(Actor::of($request), 'note', $data['body']);
        $ticket->touch();

        return response()->json(['message' => __('Record successfully created.'), 'data' => $this->present($ticket)], 201);
    }

    public function attach(Request $request, $id)
    {
        $ticket = $this->find($id);

        $data = $request->validate(['feedback_ids' => ['required', 'array', 'min:1'], 'feedback_ids.*' => ['integer']]);
        $feedbacks = $this->ownedFeedbacks($data['feedback_ids']);

        if ($feedbacks->contains(fn ($f) => $f->website_id !== $ticket->website_id)) {
            throw ValidationException::withMessages(['feedback_ids' => __('All feedback in a ticket must come from the same website.')]);
        }

        $this->link($ticket, $feedbacks);
        $ticket->log(Actor::of($request), 'feedback_linked', null, ['meta' => ['feedback_ids' => $feedbacks->pluck('id')->all()]]);

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $this->present($ticket)]);
    }

    public function detach(Request $request, $id, $feedbackId)
    {
        $ticket = $this->find($id);
        $feedback = $this->orNotFound($ticket->feedbacks()->find($feedbackId));

        $feedback->update(['ticket_id' => null]);
        $feedback->reopen();
        $ticket->log(Actor::of($request), 'feedback_unlinked', null, ['meta' => ['feedback_ids' => [$feedback->id]]]);

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $this->present($ticket)]);
    }

    public function destroy($id)
    {
        $ticket = $this->find($id);

        DB::transaction(function () use ($ticket) {
            $ticket->feedbacks()->get()->each(function (Feedback $feedback) {
                $feedback->update(['ticket_id' => null]);
                if ($feedback->status === 'ticket') {
                    $feedback->update(['status' => 'new']);
                }
            });
            $ticket->delete();
        });

        return $this->deleted();
    }

    private function find($id): FeedbackTicket
    {
        return $this->orNotFound(FeedbackTicket::ownedBy()->find($id));
    }

    private function ownedFeedbacks(array $ids)
    {
        $feedbacks = Feedback::ownedBy()->whereIn('id', $ids)->get();

        if ($feedbacks->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['feedback_ids' => __('Some feedback was not found.')]);
        }

        return $feedbacks;
    }

    private function link(FeedbackTicket $ticket, $feedbacks): void
    {
        foreach ($feedbacks as $feedback) {
            $feedback->update([
                'ticket_id'       => $ticket->id,
                'status'          => $ticket->isOpen() ? 'ticket' : $feedback->status,
                'resolved_at'     => $ticket->isOpen() ? null : $feedback->resolved_at,
                'resolution_note' => $ticket->isOpen() ? null : $feedback->resolution_note,
                'read_at'         => $feedback->read_at ?? now(),
            ]);
        }
    }

    private function present(FeedbackTicket $ticket): array
    {
        $ticket->load(['website:id,name,url', 'feedbacks', 'events' => fn ($q) => $q->orderBy('id')]);

        return [
            ...$ticket->toArray(),
            'next_stages' => FeedbackTicket::TRANSITIONS[$ticket->stage] ?? [],
        ];
    }

    private function rejected(string $message, ?array $allowed = null)
    {
        return response()->json(array_filter([
            'message'     => $message,
            'errors'      => ['stage' => [$message]],
            'next_stages' => $allowed,
        ], fn ($v) => $v !== null), 422);
    }
}
