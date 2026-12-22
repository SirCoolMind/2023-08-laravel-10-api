<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserSettingRequest;
use App\Http\Resources\UserSettingAccountResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserSettingAccountController extends Controller
{
    public function index(Request $request)
    {
        return response()->json([
            'message' => __('Record successfully retrieved.'),
            'data'    => new UserSettingAccountResource($request->user()),
        ]);
    }

    public function update(UpdateUserSettingRequest $request, $id)
    {
        $user = $request->user();

        if ((int) $user->id !== (int) $id) {
            return response()->json(['message' => __('You can only update your own account.')], 403);
        }

        $this->attemptOrFail(function () use ($request, $user) {
            DB::transaction(function () use ($request, $user) {
                $user->update($request->safe()->only(['name', 'email']));

                $user->syncAttachments(
                    $request,
                    relation: 'profileImages',
                    type: User::FileTypeProfileImage,
                    keptKey: 'profile_image',
                    uploadKey: 'profile_image_upload',
                    resizeTarget: [120, 120],
                    imageQuality: 90,
                );
            });
        });

        return $this->saved(__('Record successfully updated.'), new UserSettingAccountResource($user->refresh()));
    }
}
