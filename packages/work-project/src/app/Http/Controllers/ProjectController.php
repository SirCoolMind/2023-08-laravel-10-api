<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\WorkProject\app\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    private const SORTABLE = ['name', 'company', 'created_at', 'updated_at'];

    public function index()
    {
        $sortBy = in_array(request()->input('sort_by'), self::SORTABLE, true) ? request()->input('sort_by') : 'name';
        $search = request()->input('q');

        $records = Project::accessibleBy()
            ->with('members.user:id,name,email')
            ->withCount(['members', 'notes'])
            ->when($search, function ($query) use ($search) {
                $query->where(fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%"));
            })
            ->orderBy($sortBy, $this->sortDirection())
            ->paginate($this->perPage(10));

        return response()->json($records);
    }

    public function show($id)
    {
        $record = Project::accessibleBy()
            ->with('members.user:id,name,email')
            ->withCount(['members', 'notes'])
            ->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return response()->json(['data' => $record]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());

        $project = Project::create([...$validated, 'user_id' => $request->user()->id]);

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => $project->loadCount(['members', 'notes']),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $project = Project::accessibleBy()->find($id);

        if (!$project) {
            return $this->notFound();
        }

        if (!$project->isManageableBy($request->user())) {
            return response()->json(['message' => __('Only the project owner or an admin can edit this project.')], 403);
        }

        $project->update($request->validate($this->rules()));

        return response()->json([
            'message' => __('Record successfully updated.'),
            'data'    => $project->load('members.user:id,name,email')->loadCount(['members', 'notes']),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $project = Project::accessibleBy()->find($id);

        if (!$project) {
            return $this->notFound();
        }

        if ((int) $project->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('Only the project owner can delete this project.')], 403);
        }

        $project->delete();

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'company'     => ['nullable', 'string', 'max:255'],
        ];
    }
}
