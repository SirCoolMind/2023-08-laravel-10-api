<?php

namespace HafizRuslan\WorkProject\app\Http\Controllers;

use App\Models\User;
use HafizRuslan\WorkProject\app\Models\Project;
use HafizRuslan\WorkProject\app\Models\ProjectMember;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Str;

class ProjectMemberController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'role' => 'required|in:admin,manager,staff',
        ]);

        $user = User::firstOrCreate(
            ['email' => $request->email],
            [
                'name' => $request->name,
                'password' => bcrypt(Str::random(16)),
            ]
        );

        $existingMember = $project->members()->where('user_id', $user->id)->first();
        if ($existingMember) {
            $existingMember->update(['role' => $request->role]);
            return response()->json(['message' => __('Member role updated.'), 'data' => $existingMember->load('user')]);
        }

        $member = $project->members()->create([
            'user_id' => $user->id,
            'role' => $request->role,
        ]);

        return response()->json([
            'message' => __('Member successfully added.'),
            'data' => $member->load('user'),
        ]);
    }

    public function destroy(Project $project, $memberId)
    {
        $member = $project->members()->where('id', $memberId)->first();
        
        if (!$member) {
            return response()->json(['message' => __('Member not found.')], 404);
        }

        $member->delete();

        return response()->json(['message' => __('Member successfully removed.')]);
    }
}
