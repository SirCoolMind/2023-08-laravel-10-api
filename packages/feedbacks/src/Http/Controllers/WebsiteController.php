<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use HafizRuslan\Feedbacks\Support\EmbedSnippets;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    private const SORTABLE = ['name', 'created_at', 'feedbacks_count'];

    public function index()
    {
        $sortBy = in_array(request()->input('sort_by'), self::SORTABLE, true) ? request()->input('sort_by') : 'name';
        $search = request()->input('q');

        $records = FeedbackWebsite::ownedBy()
            ->withCount(['feedbacks', 'feedbacks as unread_count' => fn ($q) => $q->whereNull('read_at'), 'feedbacks as open_count' => fn ($q) => $q->whereIn('status', Feedback::OPEN_STATUSES), 'feedbacks as new_count' => fn ($q) => $q->where('status', 'new')])
            ->with('projects:id,website_id,name,type,folder,subfolder,repository,deploy_order')
            ->withMax('feedbacks as last_feedback_at', 'created_at')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('url', 'like', "%{$search}%")))
            ->orderBy($sortBy, $this->sortDirection())
            ->paginate($this->perPage(12));

        return response()->json($records);
    }

    public function show($id)
    {
        $website = $this->orNotFound($this->findOwned($id));

        return response()->json(['data' => $this->present($website)]);
    }

    public function store(Request $request)
    {
        $website = FeedbackWebsite::create([
            ...$this->validated($request),
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => $this->present($website),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $website = $this->orNotFound($this->findOwned($id));

        $website->update($this->validated($request));

        return response()->json([
            'message' => __('Record successfully updated.'),
            'data'    => $this->present($website),
        ]);
    }

    public function destroy($id)
    {
        $website = $this->orNotFound($this->findOwned($id));

        $website->delete();

        return $this->deleted();
    }

    public function regenerateKey($id)
    {
        $website = $this->orNotFound($this->findOwned($id));

        $website->regenerateKey();

        return response()->json([
            'message' => __('A new key was generated. Update the snippet on your website.'),
            'data'    => $this->present($website),
        ]);
    }

    private function findOwned($id): ?FeedbackWebsite
    {
        return FeedbackWebsite::ownedBy()
            ->withCount(['feedbacks', 'feedbacks as unread_count' => fn ($q) => $q->whereNull('read_at'), 'feedbacks as open_count' => fn ($q) => $q->whereIn('status', Feedback::OPEN_STATUSES), 'feedbacks as new_count' => fn ($q) => $q->where('status', 'new')])
            ->find($id);
    }

    private function present(FeedbackWebsite $website): array
    {
        return [
            ...$website->toArray(),
            'settings'      => $website->widgetSettings(),
            'hosted_url'    => route('feedbacks.hosted', $website->public_key),
            'endpoint'      => route('feedbacks.v1.public.store', $website->public_key),
            'embed_methods' => EmbedSnippets::for($website),
        ];
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name'                     => ['required', 'string', 'max:120'],
            'url'                      => ['nullable', 'url', 'max:255'],
            'allowed_origins'          => ['nullable', 'array', 'max:20'],
            'allowed_origins.*'        => ['nullable', 'string', 'max:255'],
            'is_active'                => ['sometimes', 'boolean'],
            'settings'                 => ['nullable', 'array'],
            'settings.title'           => ['nullable', 'string', 'max:80'],
            'settings.greeting'        => ['nullable', 'string', 'max:300'],
            'settings.button_label'    => ['nullable', 'string', 'max:30'],
            'settings.color'           => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.position'        => ['nullable', 'in:left,right'],
            'settings.require_email'   => ['nullable', 'boolean'],
            'settings.success_message' => ['nullable', 'string', 'max:300'],
        ]);

        if (array_key_exists('settings', $validated)) {
            $validated['settings'] = array_filter(
                array_intersect_key($validated['settings'] ?? [], FeedbackWebsite::DEFAULT_SETTINGS),
                fn ($value) => $value !== null && $value !== '',
            );
        }

        if (array_key_exists('allowed_origins', $validated)) {
            $validated['allowed_origins'] = array_values(array_filter(array_map(fn ($origin) => trim((string) $origin), $validated['allowed_origins'] ?? [])));
        }

        return $validated;
    }
}
