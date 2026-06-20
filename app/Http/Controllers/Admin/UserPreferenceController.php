<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateActiveSectionRequest;
use Illuminate\Http\JsonResponse;

class UserPreferenceController extends Controller
{
    public function updateActiveSection(UpdateActiveSectionRequest $request): JsonResponse
    {
        $activeSection = $request->validated('active_section');

        $request->user()->forceFill([
            'active_section' => $activeSection,
        ])->save();

        return response()->json([
            'active_section' => $activeSection,
        ]);
    }
}
