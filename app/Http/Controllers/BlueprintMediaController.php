<?php

namespace App\Http\Controllers;

use App\Models\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BlueprintMediaController extends Controller
{
    public function __invoke(Request $request, Blueprint $blueprint)
    {
        Gate::authorize('view', $blueprint);

        $media = $blueprint->getFirstMedia('blueprint');

        abort_unless($media !== null, 404);

        return $media->toResponse($request);
    }
}
