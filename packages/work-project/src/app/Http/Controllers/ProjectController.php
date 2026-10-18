<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use HafizRuslan\WorkProject\app\Models\Project;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ProjectController extends Controller
{
    public function index()
    {
        $sortBy = request()->input('sort_by', 'name');
        $descending = request()->input('order_by') == 'desc' ? 'DESC' : 'ASC';
        $search = request()->input('q');

        $query = Project::with('members.user');
        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        $records = $query->orderBy($sortBy, $descending)
            ->paginate(request()->input('rows_per_page', 10));

        return response()->json($records);
    }

    public function show($id)
    {
        $record = Project::with('members.user')->find($id);

        if (!$record) {
            return response()->json(['message' => __('Record not found.')], 404);
        }

        return response()->json(['data' => $record]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'company' => 'nullable|string|max:255',
        ]);

        $project = Project::create($request->only(['name', 'description', 'company']));

        return response()->json([
            'message' => __('Record successfully created.'),
            'data' => $project,
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'company' => 'nullable|string|max:255',
        ]);

        $project = Project::find($id);
        if (!$project) {
            return response()->json(['message' => __('Record not found.')], 404);
        }

        $project->update($request->only(['name', 'description', 'company']));

        return response()->json([
            'message' => __('Record successfully updated.'),
            'data' => $project,
        ]);
    }

    public function destroy($id)
    {
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['message' => __('Record not found.')], 404);
        }

        $project->delete();

        return response()->json(['message' => __('Record successfully deleted.')]);
    }
}
