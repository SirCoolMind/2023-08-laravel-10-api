<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use HafizRuslan\WorkProject\app\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProjectMemberController extends Controller
{
    public function store(Request $request, Project $project)
    {
        abort_unless($project->isManageableBy($request->user()), 403, __('Only the project owner or an admin can manage members.'));

        $validated = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role'  => ['required', 'in:admin,manager,staff'],
        ]);

        // Members are tracked as users; people without an account get one with a random password.
        $user = User::firstOrCreate(
            ['email' => Str::lower($validated['email'])],
            ['name' => $validated['name'], 'password' => Str::random(32)],
        );

        $member = $project->members()->firstOrNew(['user_id' => $user->id]);
        $isNew = !$member->exists;
        $member->role = $validated['role'];
        $member->save();

        return response()->json([
            'message' => $isNew ? __('Member successfully added.') : __('Member role updated.'),
            'data'    => $member->load('user:id,name,email'),
        ], $isNew ? 201 : 200);
    }

    public function destroy(Request $request, Project $project, $memberId)
    {
        abort_unless($project->isManageableBy($request->user()), 403, __('Only the project owner or an admin can manage members.'));

        $member = $project->members()->find($memberId);

        if (!$member) {
            return $this->notFound(__('Member not found.'));
        }

        $member->delete();

        return response()->json(['message' => __('Member successfully removed.')]);
    }
}
