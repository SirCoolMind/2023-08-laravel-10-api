<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserSettingRequest;
use App\Http\Resources\UserSettingAccountResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use SirCoolMind\UploadedFiles\app\Models\UploadedFile;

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

        try {
            DB::transaction(function () use ($request, $user) {
                $user->update($request->safe()->only(['name', 'email']));

                UploadedFile::syncFiles($user->profileImages, $request->input('profile_image'));

                if ($request->hasFile('profile_image_upload')) {
                    UploadedFile::store($user, User::FileTypeProfileImage, $request->file('profile_image_upload'), [120, 120], 90);
                }
            });
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => __('Record successfully updated.'),
            'data'    => new UserSettingAccountResource($user->refresh()),
        ]);
    }
}
