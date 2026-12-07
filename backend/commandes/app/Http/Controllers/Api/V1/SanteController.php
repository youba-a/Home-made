<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class SanteController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'service' => 'commandes',
                'statut' => 'ok',
            ],
        ]);
    }
}
