<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;

class FeedbackController extends Controller
{
    public function index($websiteId)
    {
        $website = $this->orNotFound(FeedbackWebsite::ownedBy()->find($websiteId));

        $search = request()->input('q');
        $status = request()->input('status');

        $records = $website->feedbacks()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('message', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($status === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($status === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->orderBy('created_at', $this->sortKey() === 'created_at' ? $this->sortDirection() : 'desc')
            ->orderByDesc('id')
            ->paginate($this->perPage(20));

        return response()->json($records);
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
