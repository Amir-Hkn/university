<?php

namespace App\Http\Controllers\Authentication;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthenticatedSessionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('web');

        $user->loadMissing('role');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role->code,
            'status' => $user->status->value,
        ])->header('Cache-Control', 'private, no-store');
    }
}
