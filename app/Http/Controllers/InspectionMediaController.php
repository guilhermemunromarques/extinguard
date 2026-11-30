<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response;

class InspectionMediaController extends Controller
{
    public function __invoke(Request $request, Inspection $inspection, Media $media): Response
    {
        Gate::authorize('view', $inspection);

        abort_unless(
            $media->model_type === $inspection->getMorphClass()
                && $media->model_id === $inspection->getKey()
                && $media->collection_name === 'inspection-photos',
            404,
        );

        $response = $media->toResponse($request);
        $response->headers->set('Content-Disposition', 'inline; filename="'.addslashes($media->file_name).'"');

        return $response;
    }
}
