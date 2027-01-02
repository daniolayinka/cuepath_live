<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfilePhotoController extends Controller
{
    public function show(Request $request): StreamedResponse
    {
        $path = $request->user()->profile_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['photo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:4096', 'dimensions:max_width=4096,max_height=4096']]);
        $path = $data['photo']->store('profile-photos/'.$request->user()->id, 'local');
        abort_unless(is_string($path), 503, 'Could not store the photo. Please try again.');

        return $this->replace($request->user(), $path);
    }

    public function destroy(Request $request): JsonResponse
    {
        return $this->replace($request->user(), null);
    }

    private function replace(User $account, ?string $path): JsonResponse
    {
        try {
            [$user, $previous] = DB::transaction(function () use ($account, $path): array {
                $user = User::lockForUpdate()->findOrFail($account->id);
                $previous = $user->profile_photo_path;
                $user->profile_photo_path = $path;
                $user->save();

                return [$user, $previous];
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }

        return response()->json(['profile_photo_url' => $user->profilePhotoUrl(), 'has_uploaded_photo' => $path !== null]);
    }
}
