<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class SystemStatusController extends Controller
{
    public function ping(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['status' => 'ok'],
            'message' => 'API is running correctly',
        ]);
    }

    public function adminDashboard(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Bienvenido al panel de administración',
            'data' => [
                'stats' => [
                    'users' => 150,
                    'posts' => 320,
                    'comments' => 1240,
                ],
            ],
        ]);
    }

    public function userProfile(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Perfil de usuario',
            'data' => [
                'profile' => [
                    'bio' => 'Usuario activo del sistema',
                    'posts_count' => 15,
                    'followers' => 42,
                ],
            ],
        ]);
    }
}
