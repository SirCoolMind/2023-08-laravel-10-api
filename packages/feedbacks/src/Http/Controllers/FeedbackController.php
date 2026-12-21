<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeedbackController extends Controller
{
    public function index($websiteId)
    {
        $website = $this->orNotFound(FeedbackWebsite::ownedBy()->find($websiteId));

        $search = request()->input('q');
        $status = request()->input('status');

        $records = $website->feedbacks()
            ->with('ticket:id,title,stage')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('message', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->status($status)
            ->orderBy('created_at', $this->sortKey() === 'created_at' ? $this->sortDirection() : 'desc')
            ->orderByDesc('id')
            ->paginate($this->perPage(20));

        return response()->json($records);
    }

    public function all()
    {
        $search = request()->input('q');
        $websiteId = request()->input('website_id');

        $records = Feedback::ownedBy()
            ->with(['website:id,name,url', 'ticket:id,title,stage'])
            ->when($websiteId, fn ($query) => $query->where('website_id', $websiteId))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('message', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->status(request()->input('status'))
            ->orderBy('created_at', $this->sortKey() === 'created_at' ? $this->sortDirection() : 'desc')
            ->orderByDesc('id')
            ->paginate($this->perPage(50));

        return response()->json($records);
    }

    public function show($id)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->with(['website:id,name,url', 'ticket:id,title,stage,branch'])->find($id));

        return response()->json(['data' => $feedback]);
    }

    public function resolve(Request $request, $id)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->find($id));

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);

        $feedback->close('resolved', $data['note'] ?? null);

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $feedback]);
    }

    public function setStatus(Request $request, $id)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->find($id));

        $data = $request->validate([
            'status' => ['required', Rule::in(['new', 'resolved', 'dismissed'])],
            'note'   => ['nullable', 'string', 'max:5000'],
        ]);

        if ($data['status'] === 'new') {
            $feedback->update(['ticket_id' => null]);
            $feedback->reopen();
        } else {
            $feedback->close($data['status'], $data['note'] ?? null);
        }

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $feedback->load('ticket:id,title,stage')]);
    }

    public function unresolve($id)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->find($id));

        $feedback->reopen();

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $feedback]);
    }

    public function markRead($id)
    {
        return $this->setRead($id, true);
    }

    public function markUnread($id)
    {
        return $this->setRead($id, false);
    }

    public function destroy($id)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->find($id));

        $feedback->delete();

        return $this->deleted();
    }

    private function setRead($id, bool $read)
    {
        $feedback = $this->orNotFound(Feedback::ownedBy()->find($id));

        $feedback->update(['read_at' => $read ? now() : null]);

        return response()->json(['message' => __('Record successfully updated.'), 'data' => $feedback]);
    }
}
