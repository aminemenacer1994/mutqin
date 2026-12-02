<?php

namespace App\Http\Controllers;

use App\Support\LandingPreviewAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LandingPreviewAssetController extends Controller
{
    public function __invoke(Request $request, string $asset): BinaryFileResponse
    {
        $basename = pathinfo($asset, PATHINFO_FILENAME);

        return LandingPreviewAssets::stream($basename, $request);
    }
}
