<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('profile.edit', [
            'user' => Auth::user()->loadMissing('roles'),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
        ];

        if (Schema::hasColumn('users', 'phone')) {
            $data['phone'] = $request->filled('phone') ? $request->string('phone')->toString() : null;
        }

        if ($request->filled('new_password')) {
            $data['password'] = Hash::make($request->string('new_password')->toString());
        }

        if ($request->hasFile('profile_image') && Schema::hasColumn('users', 'img')) {
            $data['img'] = $this->storeProfileImage($request, $user->img);
        }

        $user->forceFill($data)->save();

        return back()->with('success', 'Profile updated successfully.');
    }

    private function storeProfileImage(UpdateProfileRequest $request, ?string $currentImage): string
    {
        $file = $request->file('profile_image');
        abort_unless($file && $file->isValid(), 422, 'The selected profile image could not be uploaded. Please choose it again.');

        $directory = public_path('uploads/users');

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if ($currentImage) {
            $currentPath = $directory.DIRECTORY_SEPARATOR.$currentImage;

            if (File::exists($currentPath)) {
                File::delete($currentPath);
            }
        }

        $filename = 'user-'.$request->user()->id.'-'.Str::random(12).'.'.$file->getClientOriginalExtension();
        $file->move($directory, $filename);

        return $filename;
    }
}
